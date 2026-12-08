@include('notificationcenter::partials.ui')
<div class="tw-mb-2">
    <ul class="nav nav-tabs nc-tabs" role="tablist">
        <li role="presentation" class="{{ request()->routeIs('notificationcenter.groups.*') ? 'active' : '' }}">
            <a href="{{ route('notificationcenter.groups.index') }}">
                <i class="fa fa-telegram"></i> Groups
            </a>
        </li>
        <li role="presentation" class="{{ request()->routeIs('notificationcenter.destinations.*') ? 'active' : '' }}">
            <a href="{{ route('notificationcenter.destinations.index') }}">
                <i class="fa fa-crosshairs"></i> Destinations
            </a>
        </li>
        <li role="presentation" class="{{ request()->routeIs('notificationcenter.bots.*') ? 'active' : '' }}">
            <a href="{{ route('notificationcenter.bots.index') }}">
                <i class="fa fa-android"></i> Bots
            </a>
        </li>
        <li role="presentation" class="{{ request()->routeIs('notificationcenter.rules.*') ? 'active' : '' }}">
            <a href="{{ route('notificationcenter.rules.index') }}">
                <i class="fa fa-random"></i> Rules
            </a>
        </li>
        <li role="presentation" class="{{ request()->routeIs('notificationcenter.shadow.*') ? 'active' : '' }}">
            <a href="{{ route('notificationcenter.shadow.index') }}">
                <i class="fa fa-balance-scale"></i> Compare
            </a>
        </li>
        <li role="presentation" class="{{ request()->routeIs('notificationcenter.templates.*') ? 'active' : '' }}">
            <a href="{{ route('notificationcenter.templates.index') }}">
                <i class="fa fa-file-text-o"></i> Templates
            </a>
        </li>
        <li role="presentation" class="{{ request()->routeIs('notificationcenter.logs.*') ? 'active' : '' }}">
            <a href="{{ route('notificationcenter.logs.index') }}">
                <i class="fa fa-history"></i> Logs
            </a>
        </li>
        <li role="presentation" class="{{ request()->routeIs('notificationcenter.settings.*') ? 'active' : '' }}">
            <a href="{{ route('notificationcenter.settings.index') }}">
                <i class="fa fa-cog"></i> Settings
            </a>
        </li>
    </ul>
</div>
