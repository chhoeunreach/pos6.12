<?php

namespace Modules\Social\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\LoanManagement\Services\BranchPermissionService;
use Modules\LoanManagement\Services\FileUploadService;
use Modules\LoanManagement\Services\LoanNotificationService;
use Modules\Social\Entities\SocialBookmark;
use Modules\Social\Entities\SocialComment;
use Modules\Social\Entities\SocialCustomerAutoApproval;
use Modules\Social\Entities\SocialFollow;
use Modules\Social\Entities\SocialMedia;
use Modules\Social\Entities\SocialPost;
use Modules\Social\Entities\SocialReaction;
use Modules\Social\Entities\SocialReport;
use Modules\Social\Entities\SocialUserBlock;
use Modules\Social\Jobs\TranscodeFeedVideoJob;

/**
 * Facebook-style public & branch-scoped Social News Feed service backed by dedicated `social` DB (`mysql_feed`).
 */
class SocialFeedService
{
    public function __construct(
        protected BranchPermissionService $branchPerms,
        protected FileUploadService $files,
        protected LoanNotificationService $notifications,
    ) {
    }

    public function listPublicFeed(
        ?int $locationId = null,
        ?string $postType = null,
        ?int $actorId = null,
        ?int $cursor = null,
        int $limit = 15,
        string $actorType = 'customer'
    ): array {
        $limit = max(1, min($limit, 40));
        $version = (int)Cache::get('social_feed:version', 1);
        $cacheKey = sprintf(
            'social_feed:v%d:loc_%s:type_%s:cur_%s:lim_%d',
            $version,
            $locationId ?: 'all',
            $postType ?: 'all',
            $cursor ?: '0',
            $limit
        );

        $type = trim($postType ?? '');
        $postTypes = match ($type) {
            '', 'all' => [],
            'product_promo' => ['product_promo', InstallmentPost::TYPE],
            default => [$type],
        };

        $settings = SocialSettingsService::get();
        $ttl = max(0, (int)($settings['cache_ttl_seconds'] ?? config('social.cache_ttl_seconds', 45)));
        $rows = Cache::remember($cacheKey, now()->addSeconds($ttl), function () use ($locationId, $postTypes, $cursor, $limit) {
            $query = SocialPost::query()
                ->with(['media', 'sharedPost'])
                ->where('status', 'published')
                ->where('visibility', 'public')
                ->where(function ($q) {
                    $q->whereNull('published_at')->orWhere('published_at', '<=', now());
                });

            if ($locationId !== null && $locationId > 0) {
                $query->where(function ($q) use ($locationId) {
                    $q->whereNull('location_id')->orWhere('location_id', $locationId);
                });
            }

            if ($postTypes !== []) {
                $query->whereIn('post_type', $postTypes);
            }

            if ($cursor !== null && $cursor > 0) {
                $query->where('id', '<', $cursor);
            }

            return $query
                ->orderByDesc('is_pinned')
                ->orderByDesc('id')
                ->limit($limit + 1)
                ->get();
        });

        if ($actorId !== null && $actorId > 0) {
            if ($cursor === null || $cursor === 0) {
                $ownPendingQuery = SocialPost::query()
                    ->with(['media', 'sharedPost'])
                    ->where('author_type', $actorType)
                    ->where('author_id', $actorId)
                    ->where('status', 'pending');

                if ($postTypes !== []) {
                    $ownPendingQuery->whereIn('post_type', $postTypes);
                }

                $ownPending = $ownPendingQuery->orderByDesc('id')->limit(10)->get();
                if ($ownPending->isNotEmpty()) {
                    $rows = $ownPending->concat($rows)->unique('id')->values();
                }
            }

            $blockedPairs = SocialUserBlock::query()
                ->where('blocker_type', $actorType)
                ->where('blocker_id', $actorId)
                ->get(['blocked_type', 'blocked_id'])
                ->map(fn ($b) => $b->blocked_type . ':' . (int)$b->blocked_id)
                ->all();
            if (!empty($blockedPairs)) {
                $blockedLookup = array_flip($blockedPairs);
                $rows = $rows->reject(
                    fn (SocialPost $p) => isset($blockedLookup[$p->author_type . ':' . (int)$p->author_id])
                )->values();
            }
        }

        $hasMore = $rows->count() > $limit;
        $items = $hasMore ? $rows->slice(0, $limit)->values() : $rows->values();
        $nextCursor = $hasMore && $items->isNotEmpty() ? (int)$items->last()->id : null;

        $reactionsByPost = [];
        $bookmarkedPostIds = [];
        if ($actorId !== null && $actorId > 0 && $items->isNotEmpty()) {
            $postIds = $items->pluck('id')->all();
            $reactionsByPost = SocialReaction::query()
                ->where('actor_type', $actorType)
                ->where('actor_id', $actorId)
                ->whereIn('post_id', $postIds)
                ->pluck('reaction_type', 'post_id')
                ->all();
            $bookmarkedPostIds = SocialBookmark::query()
                ->where('actor_type', $actorType)
                ->where('actor_id', $actorId)
                ->whereIn('post_id', $postIds)
                ->pluck('post_id')
                ->all();
        }

        $items->transform(function (SocialPost $post) use ($reactionsByPost, $bookmarkedPostIds) {
            $myReaction = $reactionsByPost[$post->id] ?? null;
            $post->setAttribute('my_reaction', $myReaction);
            $post->setAttribute('is_liked', $myReaction !== null);
            $post->setAttribute('is_bookmarked', in_array($post->id, $bookmarkedPostIds, true));
            return $this->normalizePostMediaUrls($post);
        });

        return [
            'items' => $items,
            'next_cursor' => $nextCursor,
            'has_more' => $hasMore,
        ];
    }

    public function showPublicPost(int $postId, ?int $actorId = null, string $actorType = 'customer'): SocialPost
    {
        $post = SocialPost::query()
            ->with(['media', 'sharedPost'])
            ->where(function ($q) use ($actorId, $actorType) {
                $q->where('status', 'published');
                if ($actorId !== null && $actorId > 0) {
                    $q->orWhere(function ($own) use ($actorId, $actorType) {
                        $own->where('status', 'pending')
                            ->where('author_type', $actorType)
                            ->where('author_id', $actorId);
                    });
                }
            })
            ->findOrFail($postId);

        $reaction = $actorId
            ? SocialReaction::query()
                ->where('post_id', $post->id)
                ->where('actor_type', $actorType)
                ->where('actor_id', $actorId)
                ->value('reaction_type')
            : null;
        $isBookmarked = $actorId
            ? SocialBookmark::query()
                ->where('post_id', $post->id)
                ->where('actor_type', $actorType)
                ->where('actor_id', $actorId)
                ->exists()
            : false;

        $post->setAttribute('my_reaction', $reaction);
        $post->setAttribute('is_liked', $reaction !== null);
        $post->setAttribute('is_bookmarked', $isBookmarked);

        return $this->normalizePostMediaUrls($post);
    }

    public function incrementView(int $postId): array
    {
        try {
            $buffered = (int)Redis::incr("social_feed:views:{$postId}");
            Redis::sadd('social_feed:views_dirty', $postId);
            return ['views_count' => $buffered, 'buffered' => true];
        } catch (\Throwable $e) {
            $post = SocialPost::query()->where('status', 'published')->findOrFail($postId);
            $post->increment('views_count');
            return ['views_count' => (int)$post->views_count, 'buffered' => false];
        }
    }

    public function toggleReaction(int $postId, int $actorId, string $reactionType = 'like', string $actorType = 'customer'): array
    {
        $allowed = ['like', 'love', 'care', 'haha', 'wow', 'sad', 'angry'];
        $reactionType = in_array($reactionType, $allowed, true) ? $reactionType : 'like';
        $post = SocialPost::query()->where('status', 'published')->findOrFail($postId);

        return DB::connection('mysql_feed')->transaction(function () use ($post, $actorId, $actorType, $reactionType) {
            $existing = SocialReaction::query()
                ->where('post_id', $post->id)
                ->where('actor_type', $actorType)
                ->where('actor_id', $actorId)
                ->first();

            if ($existing && $existing->reaction_type === $reactionType) {
                $existing->delete();
                if ($post->likes_count > 0) {
                    $post->decrement('likes_count');
                }
                $myReaction = null;
            } elseif ($existing) {
                $existing->reaction_type = $reactionType;
                $existing->save();
                $myReaction = $reactionType;
            } else {
                SocialReaction::create([
                    'post_id' => $post->id,
                    'actor_type' => $actorType,
                    'actor_id' => $actorId,
                    'reaction_type' => $reactionType,
                ]);
                $post->increment('likes_count');
                $myReaction = $reactionType;
            }

            $post->refresh();
            $this->bumpFeedCacheVersion();

            return [
                'liked' => $myReaction !== null,
                'my_reaction' => $myReaction,
                'likes_count' => (int)$post->likes_count,
            ];
        });
    }

    public function toggleBookmark(int $postId, int $actorId, string $actorType = 'customer'): array
    {
        SocialPost::query()->where('status', 'published')->findOrFail($postId);

        $existing = SocialBookmark::query()
            ->where('post_id', $postId)
            ->where('actor_type', $actorType)
            ->where('actor_id', $actorId)
            ->first();

        if ($existing) {
            $existing->delete();
            return ['bookmarked' => false];
        }

        SocialBookmark::create([
            'post_id' => $postId,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
        ]);

        return ['bookmarked' => true];
    }

    public function toggleFollow(int $customerId, string $targetType, int $targetId): array
    {
        $existing = SocialFollow::query()
            ->where('follower_customer_id', $customerId)
            ->where('target_type', $targetType)
            ->where('target_id', $targetId)
            ->first();

        if ($existing) {
            $existing->delete();
            return ['following' => false];
        }

        SocialFollow::create([
            'follower_customer_id' => $customerId,
            'target_type' => $targetType,
            'target_id' => $targetId,
        ]);

        return ['following' => true];
    }

    public function sharePost(int $postId, $actor, ?string $caption = null, string $actorType = 'customer'): SocialPost
    {
        $original = SocialPost::query()->where('status', 'published')->findOrFail($postId);
        $actorName = $this->resolveActorName($actor, $actorType);

        return DB::connection('mysql_feed')->transaction(function () use ($original, $actor, $actorType, $actorName, $caption) {
            $original->increment('shares_count');

            $shared = SocialPost::create([
                'uuid' => (string)Str::uuid(),
                'business_id' => $original->business_id,
                'location_id' => $original->location_id,
                'location_name' => $original->location_name,
                'author_type' => $actorType,
                'author_id' => (int)($actor->id ?? 0),
                'author_name' => $actorName,
                'post_type' => 'share',
                'shared_post_id' => $original->id,
                'title' => $original->title,
                'content' => $caption ? trim($caption) : null,
                'visibility' => 'public',
                'status' => 'published',
                'published_at' => now(),
            ]);

            $this->bumpFeedCacheVersion();
            return $shared->load('sharedPost');
        });
    }

    public function listComments(int $postId, ?int $parentCommentId = null, int $limit = 30)
    {
        return SocialComment::query()
            ->where('post_id', $postId)
            ->where('status', 'visible')
            ->when(
                $parentCommentId === null,
                fn ($q) => $q->whereNull('parent_comment_id'),
                fn ($q) => $q->where('parent_comment_id', $parentCommentId)
            )
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 100)))
            ->get();
    }

    public function addComment(int $postId, string $actorType, int $actorId, string $actorName, string $content, ?int $parentCommentId = null): SocialComment
    {
        $post = SocialPost::query()->where('status', 'published')->findOrFail($postId);

        return DB::connection('mysql_feed')->transaction(function () use ($post, $actorType, $actorId, $actorName, $content, $parentCommentId) {
            $comment = SocialComment::create([
                'post_id' => $post->id,
                'parent_comment_id' => $parentCommentId,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'actor_name_snapshot' => $actorName,
                'content' => trim($content),
                'status' => 'visible',
            ]);

            $post->increment('comments_count');
            if ($parentCommentId) {
                SocialComment::query()->where('id', $parentCommentId)->increment('replies_count');
            }
            $this->bumpFeedCacheVersion();

            return $comment;
        });
    }

    public function createCustomerPost(
        $customer,
        array $payload,
        ?UploadedFile $imageFile = null,
        ?UploadedFile $thumbnailFile = null
    ): SocialPost {
        return $this->createActorPost($customer, 'customer', $payload, $imageFile, $thumbnailFile);
    }

    public function createActorPost(
        $actor,
        string $actorType,
        array $payload,
        ?UploadedFile $imageFile = null,
        ?UploadedFile $thumbnailFile = null
    ): SocialPost {
        $mediaUrls = isset($payload['media_urls']) && is_array($payload['media_urls'])
            ? array_values(array_filter(array_map('strval', $payload['media_urls'])))
            : [];
        $thumbnailUrl = $payload['thumbnail_url'] ?? null;

        if ($thumbnailFile) {
            $thumbUpload = $this->files->uploadChatAttachment($thumbnailFile, 'feed_thumbnails');
            if (!empty($thumbUpload['url'])) {
                $thumbnailUrl = $this->resolveAccessibleMediaUrl((string)$thumbUpload['url'], $thumbUpload['path'] ?? null);
            }
        }

        if ($imageFile) {
            $upload = $this->files->uploadChatAttachment($imageFile, 'feed_media');
            if (!empty($upload['url'])) {
                $accessibleUrl = $this->resolveAccessibleMediaUrl((string)$upload['url'], $upload['path'] ?? null);
                array_unshift($mediaUrls, $accessibleUrl);
                $thumbnailUrl = $thumbnailUrl ?: $accessibleUrl;
            }
        }

        $actorName = $this->resolveActorName($actor, $actorType);
        $businessId = $actorType === 'staff' ? $this->branchPerms->getBusinessId($actor) : null;
        $locationId = $actorType === 'staff'
            ? $this->branchPerms->resolveRequestedLocationId($actor, $payload['location_id'] ?? null)
            : ($payload['location_id'] ?? null);

        $staffCanPublish = $actorType === SocialActorResolver::ACTOR_STAFF && (
            $this->branchPerms->isOwnerOrAdmin($actor)
            || $this->branchPerms->hasPermission($actor, 'loan.feed.publish')
        );
        $isInstallment = ($payload['post_type'] ?? null) === InstallmentPost::TYPE;
        $supportsPlanColumns = Schema::connection('mysql_feed')->hasColumn('social_posts', 'down_payment')
            && Schema::connection('mysql_feed')->hasColumn('social_posts', 'installment_plans');
        $installmentPlans = $isInstallment
            ? InstallmentPost::plans($payload)
            : $this->normalizeInstallmentPlans($payload['installment_plans'] ?? null);
        $downPayment = isset($payload['down_payment']) && $payload['down_payment'] !== ''
            ? round((float)$payload['down_payment'], 2)
            : null;
        $estimatedMonthly = $payload['estimated_monthly_payment'] ?? ($isInstallment ? InstallmentPost::lowestMonthly($payload) : null);

        return DB::connection('mysql_feed')->transaction(function () use ($isInstallment, $actor, $actorType, $actorName, $businessId, $locationId, $payload, $mediaUrls, $thumbnailUrl, $staffCanPublish, $supportsPlanColumns, $installmentPlans, $downPayment, $estimatedMonthly) {
            $customerCanPublish = $actorType === SocialActorResolver::ACTOR_CUSTOMER
                && SocialCustomerAutoApproval::available()
                && SocialCustomerAutoApproval::query()->whereKey($actor->id)->exists();
            $canPublish = $staffCanPublish || $customerCanPublish;

            $attributes = [
                'uuid' => (string)Str::uuid(),
                'business_id' => $businessId,
                'location_id' => $locationId,
                'location_name' => $payload['location_name'] ?? null,
                'author_type' => $actorType,
                'author_id' => (int)($actor->id ?? 0),
                'author_name' => $actorName,
                'post_type' => $payload['post_type'] ?? (empty($mediaUrls) ? 'tips' : 'photo'),
                'title' => (string)$payload['title'],
                'content' => $isInstallment ? InstallmentPost::content($payload) : ($payload['content'] ?? null),
                'language' => $payload['language'] ?? 'km',
                'country_code' => $payload['country_code'] ?? 'KH',
                'price' => $isInstallment ? $payload['price'] : ($payload['price'] ?? null),
                'estimated_monthly_payment' => $estimatedMonthly,
                'cta_type' => $isInstallment ? 'chat' : 'none',
                'media_urls' => $mediaUrls,
                'thumbnail_url' => $thumbnailUrl ?: ($mediaUrls[0] ?? null),
                'visibility' => 'public',
                'is_pinned' => false,
                'status' => $canPublish ? 'published' : 'pending',
                'published_at' => $canPublish ? now() : null,
            ];

            if ($supportsPlanColumns) {
                $attributes['down_payment'] = $downPayment;
                $attributes['installment_plans'] = $installmentPlans ?: null;
            }

            $post = SocialPost::create($attributes);

            $this->persistMediaItems($post, $mediaUrls, $thumbnailUrl);
            $this->bumpFeedCacheVersion();

            return $post->load('media');
        });
    }

    public function deleteCustomerPost(int $customerId, int $postId): void
    {
        $this->deleteActorPost('customer', $customerId, $postId);
    }

    public function deleteActorPost(string $actorType, int $actorId, int $postId, $actorUser = null): void
    {
        $post = SocialPost::query()->findOrFail($postId);
        $isOwner = $post->author_type === $actorType && (int)$post->author_id === $actorId;
        $canModerate = $actorType === 'staff' && $actorUser && (
            $this->branchPerms->isOwnerOrAdmin($actorUser)
            || $this->branchPerms->hasPermission($actorUser, 'loan.feed.delete')
        );

        if (!$isOwner && !$canModerate) {
            abort(403, 'You can only delete your own post.');
        }

        $post->delete();
        $this->bumpFeedCacheVersion();
    }

    public function reportTarget(string $reporterType, int $reporterId, string $targetType, int $targetId, string $reason, ?string $details = null): SocialReport
    {
        return SocialReport::create([
            'target_type' => $targetType,
            'target_id' => $targetId,
            'reporter_type' => $reporterType,
            'reporter_id' => $reporterId,
            'reason' => trim($reason),
            'details' => $details ? trim($details) : null,
            'status' => 'open',
        ]);
    }

    public function blockActor(int $blockerId, string $blockedType, int $blockedId, string $blockerType = 'customer'): void
    {
        SocialUserBlock::query()->firstOrCreate([
            'blocker_type' => $blockerType,
            'blocker_id' => $blockerId,
            'blocked_type' => $blockedType,
            'blocked_id' => $blockedId,
        ]);
    }

    protected function resolveActorName($actor, string $actorType): string
    {
        if ($actorType === 'staff') {
            $name = trim((string)(
                $actor->name
                ?? trim(((string)($actor->first_name ?? '')) . ' ' . ((string)($actor->last_name ?? '')))
                ?: ($actor->username ?? 'Staff')
            ));
            return $name !== '' ? $name : 'Staff';
        }

        $name = trim((string)($actor->khmer_name ?: ($actor->name ?: ($actor->phone ?? 'Customer'))));
        return $name !== '' ? $name : 'Customer';
    }

    public function generatePresignedUpload(string $extension, string $mimeType): array
    {
        $cleanExt = preg_replace('/[^a-zA-Z0-9]/', '', $extension) ?: 'bin';
        $key = 'feed/' . now()->format('Y/m') . '/' . Str::uuid() . '.' . strtolower($cleanExt);
        $diskName = config('social.media_disk', config('filesystems.default', 'public'));
        $disk = Storage::disk($diskName);

        try {
            if (method_exists($disk, 'temporaryUploadUrl')) {
                $signed = $disk->temporaryUploadUrl($key, now()->addMinutes(10), [
                    'ContentType' => $mimeType,
                ]);
                return [
                    'upload_url' => $signed['url'] ?? null,
                    'headers' => $signed['headers'] ?? ['Content-Type' => $mimeType],
                    'storage_key' => $key,
                    'public_url' => method_exists($disk, 'url') ? $disk->url($key) : $key,
                    'direct_s3' => true,
                ];
            }
        } catch (\Throwable $e) {
            // Fall back to standard Laravel multipart upload.
        }

        return [
            'upload_url' => null,
            'storage_key' => $key,
            'public_url' => null,
            'direct_s3' => false,
        ];
    }

    public function listStaffPosts($staff, ?int $locationId = null)
    {
        if (!$this->branchPerms->isOwnerOrAdmin($staff)
            && !$this->branchPerms->hasPermission($staff, 'loan.feed.view')
            && !$this->branchPerms->hasPermission($staff, 'loan.feed.create')) {
            abort(403, 'Forbidden');
        }

        $query = SocialPost::query()
            ->with(['media'])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('is_pinned')
            ->orderByDesc('id');
        $businessId = $this->branchPerms->getBusinessId($staff);
        if ($businessId) {
            $query->where(function ($q) use ($businessId) {
                $q->whereNull('business_id')->orWhere('business_id', $businessId);
            });
        }

        $requestedLoc = $this->branchPerms->resolveRequestedLocationId($staff, $locationId);
        if ($requestedLoc !== null) {
            $query->where('location_id', $requestedLoc);
        } else {
            $permitted = $this->branchPerms->getPermittedLocationIds($staff);
            if (is_array($permitted)) {
                if (empty($permitted)) {
                    return collect();
                }
                $query->where(function ($q) use ($permitted) {
                    $q->whereNull('location_id')->orWhereIn('location_id', $permitted);
                });
            }
        }

        return $query->limit(100)->get();
    }

    public function createPost(
        $staff,
        array $payload,
        ?UploadedFile $imageFile = null,
        ?UploadedFile $thumbnailFile = null
    ): SocialPost {
        if (!$this->branchPerms->isOwnerOrAdmin($staff)
            && !$this->branchPerms->hasPermission($staff, 'loan.feed.create')) {
            abort(403, 'You do not have permission to create feed posts.');
        }

        $businessId = $this->branchPerms->getBusinessId($staff);
        $locationId = $this->branchPerms->resolveRequestedLocationId($staff, $payload['location_id'] ?? null);
        $mediaUrls = isset($payload['media_urls']) && is_array($payload['media_urls'])
            ? array_values(array_filter(array_map('strval', $payload['media_urls'])))
            : [];
        $thumbnailUrl = $payload['thumbnail_url'] ?? null;

        if ($thumbnailFile) {
            $thumbUpload = $this->files->uploadChatAttachment($thumbnailFile, 'feed_thumbnails');
            if (!empty($thumbUpload['url'])) {
                $thumbnailUrl = $this->resolveAccessibleMediaUrl((string)$thumbUpload['url'], $thumbUpload['path'] ?? null);
            }
        }

        if ($imageFile) {
            $upload = $this->files->uploadChatAttachment($imageFile, 'feed_media');
            if (!empty($upload['url'])) {
                $accessibleUrl = $this->resolveAccessibleMediaUrl((string)$upload['url'], $upload['path'] ?? null);
                array_unshift($mediaUrls, $accessibleUrl);
                $thumbnailUrl = $thumbnailUrl ?: $accessibleUrl;
            }
        }

        $status = $payload['status'] ?? 'published';
        if ($status === 'published'
            && !$this->branchPerms->isOwnerOrAdmin($staff)
            && !$this->branchPerms->hasPermission($staff, 'loan.feed.publish')) {
            $status = 'draft';
        }

        if (($payload['post_type'] ?? null) === InstallmentPost::TYPE) {
            $payload['content'] = InstallmentPost::content($payload);
            $payload['installment_plans'] = InstallmentPost::plans($payload);
            $payload['estimated_monthly_payment'] = InstallmentPost::lowestMonthly($payload);
        }

        $normalizedPlans = $this->normalizeInstallmentPlans($payload['installment_plans'] ?? null);
        $estimatedMonthly = $payload['estimated_monthly_payment'] ?? null;
        if (($estimatedMonthly === null || (float)$estimatedMonthly <= 0) && !empty($normalizedPlans)) {
            $estimatedMonthly = min(array_column($normalizedPlans, 'monthly_payment'));
        }
        $downPayment = isset($payload['down_payment']) && $payload['down_payment'] !== ''
            ? round((float)$payload['down_payment'], 2)
            : null;
        $supportsPlanColumns = Schema::connection('mysql_feed')->hasColumn('social_posts', 'down_payment')
            && Schema::connection('mysql_feed')->hasColumn('social_posts', 'installment_plans');

        return DB::connection('mysql_feed')->transaction(function () use ($staff, $payload, $businessId, $locationId, $mediaUrls, $thumbnailUrl, $status, $estimatedMonthly, $downPayment, $normalizedPlans, $supportsPlanColumns) {
            $attributes = [
                'uuid' => (string)Str::uuid(),
                'business_id' => $businessId,
                'location_id' => $locationId,
                'location_name' => $payload['location_name'] ?? null,
                'author_type' => 'staff',
                'author_id' => (int)($staff->id ?? 0),
                'author_name' => (string)($staff->name ?? $staff->username ?? 'Shop'),
                'post_type' => $payload['post_type'] ?? 'product_promo',
                'shared_post_id' => $payload['shared_post_id'] ?? null,
                'title' => (string)$payload['title'],
                'content' => $payload['content'] ?? null,
                'language' => $payload['language'] ?? 'km',
                'country_code' => $payload['country_code'] ?? 'KH',
                'pos_product_id' => $payload['pos_product_id'] ?? null,
                'price' => $payload['price'] ?? null,
                'currency' => strtoupper((string)($payload['currency'] ?? 'USD')),
                'estimated_monthly_payment' => $estimatedMonthly,
                'cta_type' => $payload['cta_type'] ?? 'chat',
                'cta_phone' => $payload['cta_phone'] ?? null,
                'media_urls' => $mediaUrls,
                'thumbnail_url' => $thumbnailUrl ?: ($mediaUrls[0] ?? null),
                'visibility' => $payload['visibility'] ?? 'public',
                'is_pinned' => (bool)($payload['is_pinned'] ?? false),
                'status' => $status,
                'published_at' => $status === 'published' ? now() : null,
            ];

            if ($supportsPlanColumns) {
                $attributes['down_payment'] = $downPayment;
                $attributes['installment_plans'] = $normalizedPlans ?: null;
            }

            $post = SocialPost::create($attributes);

            $this->persistMediaItems($post, $mediaUrls, $thumbnailUrl);
            $this->bumpFeedCacheVersion();

            if (!empty($payload['send_push']) && $status === 'published') {
                $this->broadcastNewPostToFollowers($post);
            }

            return $post->load('media');
        });
    }

    /**
     * @param mixed $rawPlans
     * @return array<int, array{months: int, monthly_payment: float}>
     */
    protected function normalizeInstallmentPlans($rawPlans): array
    {
        if (is_string($rawPlans) && trim($rawPlans) !== '') {
            $decoded = json_decode($rawPlans, true);
            $rawPlans = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($rawPlans)) {
            return [];
        }

        $byMonths = [];
        foreach ($rawPlans as $row) {
            if (!is_array($row)) {
                continue;
            }
            $months = (int)($row['months'] ?? 0);
            $monthly = isset($row['monthly_payment']) ? (float)$row['monthly_payment'] : 0.0;
            if ($months <= 0 || $months > 120 || $monthly <= 0) {
                continue;
            }
            $byMonths[$months] = [
                'months' => $months,
                'monthly_payment' => round($monthly, 2),
            ];
        }

        krsort($byMonths);
        return array_values($byMonths);
    }

    public function deletePost($staff, int $postId): void
    {
        if (!$this->branchPerms->isOwnerOrAdmin($staff)
            && !$this->branchPerms->hasPermission($staff, 'loan.feed.delete')) {
            abort(403, 'You do not have permission to delete feed posts.');
        }

        $post = SocialPost::query()->findOrFail($postId);
        if (!$this->branchPerms->canAccessLocation($staff, $post->location_id)) {
            abort(403, 'Branch access denied.');
        }

        $post->delete();
        $this->bumpFeedCacheVersion();
    }

    public function approvePost($staff, int $postId): SocialPost
    {
        if (!$this->branchPerms->isOwnerOrAdmin($staff)
            && !$this->branchPerms->hasPermission($staff, 'loan.feed.publish')
            && !$this->branchPerms->hasPermission($staff, 'loan.feed.create')
            && !$this->branchPerms->hasPermission($staff, 'loan.feed.delete')) {
            abort(403, 'You do not have permission to approve feed posts.');
        }

        $post = SocialPost::query()->with('media')->findOrFail($postId);
        if (!$this->branchPerms->canAccessLocation($staff, $post->location_id)) {
            abort(403, 'Branch access denied.');
        }

        $post->status = 'published';
        $post->published_at = $post->published_at ?: now();
        $post->save();
        $this->bumpFeedCacheVersion();

        return $post;
    }

    public function rejectPost($staff, int $postId): SocialPost
    {
        if (!$this->branchPerms->isOwnerOrAdmin($staff)
            && !$this->branchPerms->hasPermission($staff, 'loan.feed.publish')
            && !$this->branchPerms->hasPermission($staff, 'loan.feed.create')
            && !$this->branchPerms->hasPermission($staff, 'loan.feed.delete')) {
            abort(403, 'You do not have permission to reject feed posts.');
        }

        $post = SocialPost::query()->with('media')->findOrFail($postId);
        if (!$this->branchPerms->canAccessLocation($staff, $post->location_id)) {
            abort(403, 'Branch access denied.');
        }

        $post->status = 'rejected';
        $post->save();
        $this->bumpFeedCacheVersion();

        return $post;
    }

    public function listReports($staff)
    {
        if (!$this->branchPerms->isOwnerOrAdmin($staff)
            && !$this->branchPerms->hasPermission($staff, 'loan.feed.delete')) {
            abort(403, 'Forbidden');
        }

        return SocialReport::query()
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->limit(100)
            ->get();
    }

    public function resolveReport($staff, int $reportId, string $action): SocialReport
    {
        if (!$this->branchPerms->isOwnerOrAdmin($staff)
            && !$this->branchPerms->hasPermission($staff, 'loan.feed.delete')) {
            abort(403, 'Forbidden');
        }

        $report = SocialReport::query()->findOrFail($reportId);
        if ($action === 'hide_target') {
            if ($report->target_type === 'post') {
                SocialPost::query()->where('id', $report->target_id)->update(['status' => 'flagged']);
            } elseif ($report->target_type === 'comment') {
                SocialComment::query()->where('id', $report->target_id)->update(['status' => 'hidden']);
            }
            $this->bumpFeedCacheVersion();
            $report->status = 'reviewed';
        } else {
            $report->status = 'dismissed';
        }
        $report->save();

        return $report;
    }

    protected function persistMediaItems(SocialPost $post, array $mediaUrls, ?string $thumbnailUrl): void
    {
        foreach ($mediaUrls as $idx => $url) {
            $isVideo = $this->isVideoUrl($url);

            $media = SocialMedia::create([
                'post_id' => $post->id,
                'media_type' => $isVideo ? 'video' : 'image',
                'storage_provider' => config('social.media_disk', config('filesystems.default', 's3')),
                'storage_key' => $url,
                'thumbnail_key' => $idx === 0 ? ($thumbnailUrl ?: $url) : $url,
                'sort_order' => $idx,
            ]);

            if ($isVideo && !empty(SocialSettingsService::get()['allow_video_transcode'])) {
                try {
                    $pending = TranscodeFeedVideoJob::dispatch((int)$media->id, (string)$url);
                    if (config('queue.default') === 'sync') {
                        $pending->afterResponse();
                    }
                } catch (\Throwable $e) {
                    Log::warning('Social video transcode dispatch failed: ' . $e->getMessage());
                }
            }
        }
    }

    protected function isVideoUrl(string $url): bool
    {
        $path = strtolower((string)parse_url($url, PHP_URL_PATH) ?: $url);

        foreach (['.mp4', '.mov', '.m4v', '.webm', '.mkv', '.avi', '.3gp'] as $ext) {
            if (str_contains($path, $ext)) {
                return true;
            }
        }

        return false;
    }

    protected function resolveAccessibleMediaUrl(string $rawUrl, ?string $storedPath = null): string
    {
        $cleanPath = ltrim(str_replace('\\', '/', trim((string)$storedPath)), '/');
        if ($cleanPath === '') {
            $parsed = (string)parse_url($rawUrl, PHP_URL_PATH);
            $idx = strpos($parsed, '/storage/');
            if ($idx !== false) {
                $cleanPath = ltrim(substr($parsed, $idx + strlen('/storage/')), '/');
            }
        }

        if ($cleanPath !== '' && !is_file(public_path('storage/' . $cleanPath))) {
            return '/api/social/public/media?path=' . rawurlencode($cleanPath);
        }

        return $rawUrl;
    }

    protected function normalizePostMediaUrls(SocialPost $post): SocialPost
    {
        if (is_string($post->thumbnail_url) && $post->thumbnail_url !== '') {
            $post->thumbnail_url = $this->resolveAccessibleMediaUrl($post->thumbnail_url);
        }
        if (is_array($post->media_urls)) {
            $post->media_urls = array_map(
                fn ($u) => is_string($u) && $u !== '' ? $this->resolveAccessibleMediaUrl($u) : $u,
                $post->media_urls
            );
        }
        if ($post->relationLoaded('media')) {
            foreach ($post->media as $media) {
                if (is_string($media->storage_key) && $media->storage_key !== '') {
                    $media->storage_key = $this->resolveAccessibleMediaUrl($media->storage_key);
                }
                if (is_string($media->thumbnail_key) && $media->thumbnail_key !== '') {
                    $media->thumbnail_key = $this->resolveAccessibleMediaUrl($media->thumbnail_key);
                }
            }
        }
        return $post;
    }

    protected function broadcastNewPostToFollowers(SocialPost $post): void
    {
        $customerIds = SocialFollow::query()
            ->when(
                $post->location_id,
                fn ($q) => $q->where('target_type', 'branch')->where('target_id', $post->location_id),
                fn ($q) => $q->where('target_type', 'business')
            )
            ->pluck('follower_customer_id')
            ->unique()
            ->take(200)
            ->all();

        foreach ($customerIds as $customerId) {
            $this->notifications->notifyUser(
                'customer',
                (int)$customerId,
                'system',
                $post->title,
                Str::limit((string)($post->content ?? 'New promotion posted'), 120),
                ['post_id' => $post->id],
                $post->business_id,
                $post->location_id
            );
        }
    }

    protected function bumpFeedCacheVersion(): void
    {
        try {
            $current = (int)Cache::get('social_feed:version', 1);
            Cache::put('social_feed:version', $current + 1, now()->addDays(7));
        } catch (\Throwable $e) {
            // Ignore cache failure.
        }
    }
}
