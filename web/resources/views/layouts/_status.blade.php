@if (session('status'))
    <div class="alert alert--success" role="status"
        @if (! session('status_persistent') && ! $errors->any()) data-success-notice @endif
    >{{ session('status') }}</div>
@endif
