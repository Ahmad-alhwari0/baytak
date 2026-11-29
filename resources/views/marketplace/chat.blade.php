@extends('layouts.workspace')
@section('title', __('Messages'))
@section('page', 'chat')
@section('content')
@php($chatLabels = ['Conversations', 'Contact support', 'Choose a conversation', 'No conversations yet.', 'No messages yet.', 'Chat sign in', 'Loading conversations...', 'Connecting live chat...', 'Live chat connected', 'Live chat disconnected. Reconnecting if possible.', 'Live chat could not subscribe. Refresh to retry.', 'Refresh chat', 'Conversation is closed.', 'Conversation unavailable.', 'Property conversation', 'Support conversation', 'Conversation', 'New activity', 'Older messages', 'Newer messages', 'Latest messages', 'New messages may be available.', 'Checking message...', 'Message blocked. Edit your message to keep communication inside Baytak.', 'Message moderation unavailable. The message was not delivered. Try again later.', 'Message delivery could not be confirmed. Retry the same text to avoid duplicates.', 'Reply to message', 'Cancel reply', 'Replying to', 'React to message', 'Remove my reaction', 'Your reaction', 'View property', 'Previous', 'Next', 'open', 'closed', 'Chat request failed.'])
<div class="container section" data-chat-panel data-conversation="{{ request()->route('conversation') }}" data-chat-labels="{{ json_encode(array_combine($chatLabels, array_map(fn ($key) => __($key), $chatLabels)), JSON_UNESCAPED_UNICODE) }}">
    <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between mb-3">
        <h1 class="h3 mb-0">{{ __('Messages') }}</h1>
        <div class="d-flex flex-wrap gap-2">
            <button data-chat-support class="btn btn-outline-primary" type="button" hidden>{{ __('Contact support') }}</button>
            <button data-chat-refresh class="btn btn-outline-primary" type="button" hidden>{{ __('Refresh chat') }}</button>
        </div>
    </div>
    <p data-chat-access role="status">{{ __('Loading conversations...') }}</p>
    <div data-chat-login class="d-flex gap-2" hidden>
        <a class="btn btn-accent" href="{{ route('login') }}">{{ __('Log in') }}</a>
        <a class="btn btn-outline-primary" href="{{ route('ui.admin.login') }}">{{ __('Sign in as administrator') }}</a>
    </div>
    <div data-chat-content hidden>
        <p data-chat-connection class="small text-muted" role="status">{{ __('Connecting live chat...') }}</p>
        <p data-chat-status class="small text-danger" role="alert" hidden></p>
        <div class="baytak-chat">
            <aside class="baytak-chat-list panel p-0">
                <h2 class="h6 px-3 pt-3">{{ __('Conversations') }}</h2>
                <div data-conversation-list class="d-grid"></div>
                <nav data-conversation-pages class="d-flex flex-wrap gap-2 p-3" aria-label="{{ __('Conversation result pages') }}"></nav>
            </aside>
            <section class="baytak-chat-thread panel p-0">
                <p data-chat-placeholder class="p-4 text-muted">{{ __('Choose a conversation') }}</p>
                <div data-chat-thread hidden>
                    <header class="baytak-chat-head p-3">
                        <div class="d-flex align-items-center gap-3">
                            <span class="baytak-chat-avatar" data-chat-avatar aria-hidden="true"></span>
                            <div><h2 data-chat-name class="h5 mb-1"></h2><p data-chat-type class="small text-muted mb-0"></p></div>
                        </div>
                        <a data-chat-property class="small" hidden>{{ __('View property') }}</a>
                        <span data-chat-thread-status class="small text-muted"></span>
                    </header>
                    <div class="px-3 pt-3 d-flex flex-wrap gap-2" data-message-pages></div>
                    <p data-chat-new class="small text-muted px-3" hidden>{{ __('New messages may be available.') }}</p>
                    <div data-chat-messages class="baytak-chat-body" aria-live="polite" aria-label="{{ __('Messages') }}"></div>
                    <div class="p-3 baytak-chat-compose">
                        <p class="small text-muted">{{ __('Keep communication inside Baytak. Do not share phone numbers, emails or social accounts.') }}</p>
                        <p data-chat-closed class="text-muted" hidden>{{ __('Conversation is closed.') }}</p>
                        <form data-chat-form hidden>
                            <div data-chat-reply class="p-2 mb-2 rounded bg-light d-flex justify-content-between gap-2 align-items-center" hidden>
                                <span data-chat-reply-text class="small text-break"></span>
                                <button type="button" data-cancel-reply class="btn btn-sm btn-outline-primary">{{ __('Cancel reply') }}</button>
                            </div>
                            <label for="chat-body-input" class="visually-hidden">{{ __('Write a message') }}</label>
                            <textarea id="chat-body-input" name="body" class="form-control mb-2" rows="3" maxlength="2000" placeholder="{{ __('Write a message') }}" required></textarea>
                            <button type="submit" class="btn btn-accent">{{ __('Send message') }}</button>
                        </form>
                        <p data-chat-send-status class="small mt-2 mb-0" role="status" aria-live="polite"></p>
                    </div>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection
