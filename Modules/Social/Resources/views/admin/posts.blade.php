@extends('social::layouts.master')
@section('page_title', 'Social Platform — Feed & Sample Posts')
@section('module_content')
<div class="row">
    <div class="col-md-3 col-sm-6">
        <div class="info-box">
            <span class="info-box-icon bg-aqua"><i class="fa fa-newspaper-o"></i></span>
            <div class="info-box-content">
                <span class="info-box-text">Total Posts</span>
                <span class="info-box-number">{{ $stats['total_posts'] }}</span>
                <small>{{ $stats['published_posts'] }} published • {{ $stats['pending_posts'] ?? 0 }} pending</small>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="info-box">
            <span class="info-box-icon bg-green"><i class="fa fa-thumbs-up"></i></span>
            <div class="info-box-content">
                <span class="info-box-text">Reactions & Comments</span>
                <span class="info-box-number">{{ $stats['total_reactions'] }} / {{ $stats['total_comments'] }}</span>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="info-box">
            <span class="info-box-icon bg-yellow"><i class="fa fa-flag"></i></span>
            <div class="info-box-content">
                <span class="info-box-text">Open Reports</span>
                <span class="info-box-number">{{ $stats['open_reports'] }}</span>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="info-box">
            <span class="info-box-icon bg-{{ !empty($settings['api_enabled']) ? 'blue' : 'red' }}"><i class="fa fa-plug"></i></span>
            <div class="info-box-content">
                <span class="info-box-text">API Status ({{ strtoupper($settings['mode'] ?? 'sample') }})</span>
                <span class="info-box-number">{{ !empty($settings['api_enabled']) ? 'ON' : 'OFF' }}</span>
            </div>
        </div>
    </div>
</div>

<div class="box box-primary">
    <div class="box-header with-border">
        <h3 class="box-title">Create New Post (or Sample Post)</h3>
        <div class="box-tools pull-right">
            <form method="post" action="{{ route('social.admin.posts.seed_sample') }}" style="display:inline;">
                @csrf
                <button type="submit" class="btn btn-sm btn-warning">
                    <i class="fa fa-magic"></i> Seed 3 Sample Posts
                </button>
            </form>
        </div>
    </div>
    <div class="box-body">
        <form method="post" action="{{ route('social.admin.posts.store') }}" enctype="multipart/form-data" id="social-post-form">
            @csrf
            <div class="row">
                <div class="col-md-5 form-group">
                    <label>Title *</label>
                    <input type="text" name="title" value="{{ old('title') }}" class="form-control" required placeholder="e.g. iPhone 16 Pro Max — Installment Promotion">
                </div>
                <div class="col-md-3 form-group">
                    <label>Post Type</label>
                    <select name="post_type" id="social-post-type" class="form-control">
                        <option value="product_promo" {{ old('post_type') === 'product_promo' ? 'selected' : '' }}>Product Promotion</option>
                        <option value="installment" {{ old('post_type') === 'installment' ? 'selected' : '' }}>លក់រំលស់</option>
                        <option value="photo" {{ old('post_type') === 'photo' ? 'selected' : '' }}>Photo</option>
                        <option value="video" {{ old('post_type') === 'video' ? 'selected' : '' }}>Video</option>
                        <option value="announcement" {{ old('post_type') === 'announcement' ? 'selected' : '' }}>Announcement</option>
                        <option value="tips" {{ old('post_type') === 'tips' ? 'selected' : '' }}>News / Tips</option>
                    </select>
                </div>
                <div class="col-md-2 form-group">
                    <label>Price</label>
                    <input type="number" step="0.01" name="price" min="0" value="{{ old('price') }}" class="form-control" placeholder="1199">
                </div>
                <div class="col-md-2 form-group" data-standard-post>
                    <label>Monthly Est.</label>
                    <input type="number" step="0.01" name="estimated_monthly_payment" value="{{ old('estimated_monthly_payment') }}" class="form-control" placeholder="58">
                </div>
            </div>
            <fieldset id="social-installment-fields" class="row" hidden disabled>
                <div class="col-md-3 form-group">
                    <label for="social-down-payment">កក់មុន ($)</label>
                    <input id="social-down-payment" name="down_payment" type="number" min="0" step="0.01" required
                        value="{{ old('down_payment') }}" class="form-control">
                </div>
                @foreach([12, 6, 3] as $months)
                    <div class="col-md-3 form-group">
                        <label for="social-monthly-{{ $months }}">{{ $months }} ខែ · បង់ក្នុង ១ ខែ ($)</label>
                        <input id="social-monthly-{{ $months }}" name="monthly_{{ $months }}" type="number" min="0.01"
                            step="0.01" required value="{{ old('monthly_' . $months) }}" class="form-control">
                        <small class="text-muted" data-installment-total="{{ $months }}"></small>
                    </div>
                @endforeach
                <div class="col-xs-12">
                    <pre id="social-installment-preview" style="white-space:pre-wrap; font:inherit"></pre>
                </div>
            </fieldset>
            <div class="row">
                <div class="col-md-6 form-group" data-standard-post>
                    <label>Content</label>
                    <textarea name="content" rows="2" class="form-control" placeholder="Post details, installment terms, shop contact...">{{ old('content') }}</textarea>
                </div>
                <div class="col-md-3 form-group">
                    <label>Image / Video File</label>
                    <input type="file" name="file" class="form-control">
                </div>
                <div class="col-md-3 form-group">
                    <label>Status & Pin</label>
                    <div class="input-group">
                        <select name="status" class="form-control">
                            <option value="published" {{ old('status') === 'published' ? 'selected' : '' }}>Published</option>
                            <option value="draft" {{ old('status') === 'draft' ? 'selected' : '' }}>Draft</option>
                        </select>
                    </div>
                    <label style="margin-top:6px;">
                        <input type="checkbox" name="is_pinned" value="1" {{ old('is_pinned') ? 'checked' : '' }}> Pin to top of feed
                    </label>
                </div>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fa fa-paper-plane"></i> Publish to Social Feed</button>
        </form>
    </div>
</div>

<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title">Posts in <code>social.social_posts</code></h3>
    </div>
    <div class="box-body table-responsive">
        <table class="table table-bordered table-striped">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Title</th>
                    <th>Type</th>
                    <th>Price / Monthly</th>
                    <th>Engagement</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($posts as $post)
                    <tr>
                        <td>#{{ $post->id }}</td>
                        <td>
                            <strong>{{ $post->title }}</strong>
                            @if($post->author_type === 'customer' && $post->author_id)
                                <div class="text-muted">
                                    {{ $post->author_name }} (#{{ $post->author_id }})
                                    @if($canManageAutoApproval)
                                        <a href="{{ route('social.admin.settings.index', ['customer_id' => $post->author_id]) }}#customer-auto-approval">Auto-approval settings</a>
                                    @endif
                                </div>
                            @endif
                            @if($post->is_pinned)
                                <span class="label label-info">Pinned</span>
                            @endif
                            <br>
                            @if($post->post_type === 'installment')
                                <span style="white-space:pre-line">{{ $post->content }}</span>
                            @else
                                <small class="text-muted">{{ \Illuminate\Support\Str::limit($post->content, 90) }}</small>
                            @endif
                        </td>
                        <td><span class="label label-default">{{ $post->post_type === 'installment' ? 'លក់រំលស់' : $post->post_type }}</span></td>
                        <td>
                            @if($post->post_type !== 'installment' && $post->price)
                                {{ $post->currency }} {{ number_format($post->price, 2) }}
                            @endif
                            @if($post->estimated_monthly_payment)
                                <br><small class="text-success">~{{ $post->currency }} {{ number_format($post->estimated_monthly_payment, 2) }}/mo</small>
                            @endif
                        </td>
                        <td>
                            <small>
                                <i class="fa fa-thumbs-up"></i> {{ $post->likes_count }} &nbsp;
                                <i class="fa fa-comment"></i> {{ $post->comments_count }} &nbsp;
                                <i class="fa fa-share"></i> {{ $post->shares_count }} &nbsp;
                                <i class="fa fa-eye"></i> {{ $post->views_count }}
                            </small>
                        </td>
                        <td>
                            <span class="label label-{{ $post->status === 'published' ? 'success' : (in_array($post->status, ['flagged', 'rejected'], true) ? 'danger' : 'warning') }}">
                                {{ strtoupper($post->status) }}
                            </span>
                        </td>
                        <td style="white-space:nowrap;">
                            <form method="post" action="{{ route('social.admin.posts.pin', $post->id) }}" style="display:inline;">
                                @csrf
                                <button class="btn btn-xs btn-default" title="Toggle Pin">
                                    <i class="fa fa-thumb-tack"></i>
                                </button>
                            </form>
                            <form method="post" action="{{ route('social.admin.posts.status', $post->id) }}" style="display:inline;">
                                @csrf
                                <button class="btn btn-xs {{ $post->status === 'pending' ? 'btn-success' : 'btn-info' }}" title="{{ $post->status === 'pending' ? 'Approve & Publish' : 'Toggle Publish/Draft' }}">
                                    {{ $post->status === 'published' ? 'Draft' : ($post->status === 'pending' ? 'Approve' : 'Publish') }}
                                </button>
                            </form>
                            @if($post->status === 'pending')
                            <form method="post" action="{{ route('social.admin.posts.reject', $post->id) }}" style="display:inline;" onsubmit="return confirm('Reject this post?');">
                                @csrf
                                <button class="btn btn-xs btn-warning" title="Reject Post">Reject</button>
                            </form>
                            @endif
                            <form method="post" action="{{ route('social.admin.posts.destroy', $post->id) }}" style="display:inline;" onsubmit="return confirm('Delete this post?');">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-xs btn-danger"><i class="fa fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted" style="padding:24px;">
                            No posts yet in <code>social.social_posts</code>. Click <strong>Seed 3 Sample Posts</strong> above or create your first post!
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@section('module_js')
<script>
    (() => {
        const form = document.getElementById('social-post-form');
        const type = document.getElementById('social-post-type');
        const installments = document.getElementById('social-installment-fields');
        const preview = document.getElementById('social-installment-preview');
        const price = form.elements.namedItem('price');
        const down = form.elements.namedItem('down_payment');

        function cents(value) {
            const match = /^(\d{1,14})(?:\.(\d{1,2}))?$/.exec(value);
            return match ? BigInt(match[1] + (match[2] || '').padEnd(2, '0')) : null;
        }

        function amount(value) {
            if (value === null) return '—';
            const fraction = value % 100n;
            return value / 100n + (fraction === 0n ? '' : '.' + String(fraction).padStart(2, '0'));
        }

        function updatePreview() {
            const deposit = cents(down.value);
            const cashPrice = cents(price.value);
            down.setCustomValidity(
                deposit !== null && cashPrice !== null && deposit > cashPrice
                    ? 'ប្រាក់កក់មុនត្រូវតិចជាង ឬស្មើតម្លៃទំនិញ។'
                    : ''
            );
            const lines = [
                form.elements.namedItem('title').value.trim(),
                'តម្លៃ ' + amount(cashPrice) + '$',
                '',
                'កក់មុន ' + amount(deposit) + ' $',
            ];

            const labels = {
                12: '12ខែ បង់ ១ខែ/ ',
                6: '6ខែ បង់ ១ខែ / ',
                3: '3ខែ បង់ 1ខែ / ',
            };
            for (const months of [12, 6, 3]) {
                const monthly = cents(form.elements.namedItem('monthly_' + months).value);
                lines.push(labels[months] + amount(monthly) + '$');
                const total = installments.querySelector('[data-installment-total="' + months + '"]');
                total.textContent = deposit === null || monthly === null
                    ? ''
                    : 'សរុបរួមកក់ ' + amount(deposit + monthly * BigInt(months)) + '$';
            }

            preview.textContent = lines.join('\n');
        }

        function updateType() {
            const isInstallment = type.value === 'installment';
            installments.hidden = installments.disabled = !isInstallment;
            price.required = isInstallment;
            price.min = isInstallment ? '0.01' : '0';
            for (const group of form.querySelectorAll('[data-standard-post]')) {
                group.hidden = isInstallment;
                group.querySelector('input, textarea').disabled = isInstallment;
            }
            if (isInstallment) updatePreview();
        }

        type.addEventListener('change', updateType);
        form.addEventListener('input', () => {
            if (!installments.disabled) updatePreview();
        });
        updateType();
    })();
</script>
@endsection
