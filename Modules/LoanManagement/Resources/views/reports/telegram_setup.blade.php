@extends('loanmanagement::layouts.app')
@section('title', $isKhmer ? 'របាយការណ៍ Telegram' : 'Telegram Reports')
@section('hide_breadcrumb', '1')

@php $text = fn ($en, $km) => $isKhmer ? $km : $en; @endphp

@section('content_body')
<div style="max-width:720px;margin:30px auto;background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:24px">
    <h1 style="margin:0 0 10px;font-size:20px;font-weight:700"><i class="fa fa-paper-plane" aria-hidden="true"></i> {{ $text('Telegram Reports need to be installed', 'ត្រូវដំឡើងរបាយការណ៍ Telegram ជាមុនសិន') }}</h1>
    <p>{{ $text('The tables for Telegram groups, schedule and send log are not in the loan database yet.', 'តារាងសម្រាប់ក្រុម Telegram កាលវិភាគ និងកំណត់ត្រាការផ្ញើ មិនទាន់មានក្នុង database កម្ចីនៅឡើយ។') }}</p>

    @if($canInstall)
        <form method="POST" action="{{ route('loan-management.reports.telegram.install') }}" style="margin:16px 0">
            @csrf
            <button type="submit" class="btn btn-primary"><i class="fa fa-download" aria-hidden="true"></i> {{ $text('Install now', 'ដំឡើងឥឡូវ') }}</button>
        </form>
    @else
        <div class="alert alert-info">{{ $text('Ask an administrator to install it.', 'សូមស្នើអ្នកគ្រប់គ្រងប្រព័ន្ធឱ្យដំឡើង។') }}</div>
    @endif

    <p style="color:#64748b;font-size:13px;margin-bottom:6px">{{ $text('Or on the server:', 'ឬរត់នៅលើ server៖') }}</p>
    <pre style="margin:0">php artisan loan-management:upgrade-features</pre>
</div>
@endsection
