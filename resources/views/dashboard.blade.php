@extends('layout')

@section('styles')
    ul.videos { list-style: none; margin: 0 0 16px; padding: 0; }
    ul.videos li { display: flex; gap: 12px; align-items: center; padding: 8px 0; border-top: 1px solid var(--border); }
    ul.videos .thumb { flex: none; display: block; width: 160px; aspect-ratio: 16 / 9; border-radius: 6px; overflow: hidden; background: var(--border); }
    ul.videos .thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
    ul.videos .info { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4px; }
    ul.videos .video-title { font-weight: 500; text-decoration: none; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
    ul.videos .video-title:hover { text-decoration: underline; }
    ul.videos .meta { display: flex; align-items: center; gap: 6px; font-size: 13px; color: var(--muted); }
    ul.videos .meta .avatar { width: 20px; height: 20px; font-size: 11px; }
    ul.videos li.busy { opacity: .5; }
    @media (max-width: 520px) { ul.videos .thumb { width: 112px; } }
@endsection

@section('content')
    {{-- Login --}}
    <section class="card">
        <div class="row">
            @if (! $configured)
                <span>Set <code>GOOGLE_CLIENT_ID</code> and <code>GOOGLE_CLIENT_SECRET</code> in <code>.env</code> to enable login.</span>
            @elseif ($connected)
                <span>✅ Connected to YouTube</span>
                <span class="spacer"></span>
                <form method="post" action="{{ route('auth.logout') }}">@csrf<button>Disconnect</button></form>
            @else
                <span>Not connected.</span>
                <span class="spacer"></span>
                <a class="button primary" href="{{ route('auth.google') }}">Log in with Google</a>
            @endif
        </div>
    </section>

    {{-- Subscriptions, playlists, last check --}}
    <section class="card">
        <div class="row">
            <form method="post" action="{{ route('subscriptions.refresh') }}" data-busy="Loading subscriptions…">
                @csrf<button @disabled(! $connected)>Refresh subscriptions</button>
            </form>
            <span><span class="stat">{{ $subscriptionCount }}</span> <span class="muted">subscriptions,</span>
                <span class="stat">{{ $activeChannelCount }}</span> <span class="muted">with a target playlist</span></span>
        </div>
        <div class="row">
            <form method="post" action="{{ route('playlists.refresh') }}" data-busy="Loading playlists…">
                @csrf<button @disabled(! $connected)>Refresh playlists</button>
            </form>
            <span><span class="stat">{{ $playlistCount }}</span> <span class="muted">playlists, default:</span>
                <span class="stat">{{ $defaultPlaylist?->title ?? 'none' }}</span></span>
            <a href="{{ route('channels.index') }}">Manage channels →</a>
        </div>
        <div class="row">
            <form method="post" action="{{ route('videos.load') }}" data-busy="Checking channels for new videos…">
                @csrf<button class="primary" @disabled(! $connected)>Load new videos</button>
            </form>
            <span class="muted">Last check:</span>
            <span class="stat">{{ $lastRequestAt?->setTimezone($tz)->format('Y-m-d H:i') ?? 'never' }}</span>
        </div>
        <details class="row" style="margin-top: 12px">
            <summary class="muted">Change last check time</summary>
            <form method="post" action="{{ route('last-request.update') }}" class="row" style="margin-top: 8px">
                @csrf
                <input type="datetime-local" name="last_request_at" required
                       value="{{ ($lastRequestAt ?? now())->setTimezone($tz)->format('Y-m-d\TH:i') }}">
                <span class="muted">{{ $tz }}</span>
                <button>Save</button>
            </form>
        </details>
    </section>

    {{-- Pending videos, grouped by target playlist --}}
    @if ($pendingByPlaylist->isNotEmpty())
        <section class="card" id="pending">
            @foreach ($pendingByPlaylist as $playlistId => $videos)
                <h2 class="row" style="gap: 8px">
                    @if ($hues->has($playlistId))<span class="dot" style="--h: {{ $hues[$playlistId] }}"></span>@endif
                    <span class="count">{{ $videos->count() }}</span> → {{ $videos->first()->playlist?->title ?? $playlistId }}
                </h2>
                <ul class="videos">
                    @foreach ($videos as $video)
                        <li data-add="{{ route('videos.add', $video) }}">
                            {{-- Thumbnail straight from YouTube's image CDN, no API call needed --}}
                            <a class="thumb" href="https://www.youtube.com/watch?v={{ $video->video_id }}" target="_blank" rel="noopener" tabindex="-1" aria-hidden="true">
                                <img src="https://i.ytimg.com/vi/{{ $video->video_id }}/mqdefault.jpg" alt="" loading="lazy" referrerpolicy="no-referrer">
                            </a>
                            <span class="info">
                                <a class="video-title" href="https://www.youtube.com/watch?v={{ $video->video_id }}" target="_blank" rel="noopener">{{ $video->title }}</a>
                                <span class="meta">
                                    <x-avatar :url="$video->subscription?->thumbnail_url" :title="$video->channel_title" />
                                    {{ $video->channel_title }} · {{ $video->published_at->setTimezone($tz)->format('m-d H:i') }}
                                </span>
                                @if ($video->error)<span class="error">{{ $video->error }}</span>@endif
                            </span>
                            <form method="post" action="{{ route('videos.remove', $video) }}" data-remove>
                                @csrf @method('delete')<button class="link" title="Skip this video">✕</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endforeach
            <div class="row">
                <form method="post" action="{{ route('videos.accept') }}" id="accept" data-finish="{{ route('videos.accept.finish') }}">
                    @csrf<button class="primary">Accept – add to playlists</button>
                </form>
                <form method="post" action="{{ route('videos.discard') }}">
                    @csrf<button>Discard</button>
                </form>
            </div>
        </section>
    @endif
@endsection

@section('scripts')
<script>
    const token = document.querySelector('meta[name=csrf-token]').content;

    // Take a video off the list, updating its playlist's count and dropping emptied groups
    function removeItem(item) {
        const list = item.parentElement;
        const heading = list.previousElementSibling;
        item.remove();
        const left = list.children.length;
        if (left) {
            heading.querySelector('.count').textContent = left;
        } else {
            heading.remove();
            list.remove();
        }
        if (!document.querySelector('#pending ul.videos')) {
            document.getElementById('pending').remove(); // nothing left to accept or discard
        }
    }

    function showError(item, message) {
        let error = item.querySelector('.info .error');
        if (!error) {
            error = document.createElement('span');
            error.className = 'error';
            item.querySelector('.info').append(error);
        }
        error.textContent = message;
    }

    // Skip a video in place instead of reloading, so the page keeps its scroll position
    document.querySelectorAll('form[data-remove]').forEach(form => {
        form.addEventListener('submit', async event => {
            event.preventDefault();
            form.querySelector('button').disabled = true;
            try {
                const res = await fetch(form.action, {
                    method: 'POST', // with the form's _method=delete field
                    headers: { 'Accept': 'application/json' },
                    body: new FormData(form),
                });
                if (!res.ok) throw new Error(res.status);
            } catch {
                form.submit(); // fall back to the normal round trip, which shows any error
                return;
            }
            removeItem(form.closest('li'));
        });
    });

    // Accept: add the videos one request at a time, in list order, so the page shows
    // progress and stays usable instead of waiting for the whole run
    const accept = document.getElementById('accept');
    const warnBeforeLeaving = event => event.preventDefault();
    accept?.addEventListener('submit', async event => {
        event.preventDefault();
        const button = accept.querySelector('button');
        const items = [...document.querySelectorAll('#pending li[data-add]')];
        const result = { added: 0, failed: 0, stopped: null };
        document.querySelectorAll('#pending button').forEach(b => b.disabled = true);
        addEventListener('beforeunload', warnBeforeLeaving);

        for (const [i, item] of items.entries()) {
            button.textContent = `Adding ${i + 1} of ${items.length}…`;
            item.classList.add('busy');
            let outcome;
            try {
                const res = await fetch(item.dataset.add, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                });
                if (!res.ok) throw new Error(`HTTP ${res.status}`);
                outcome = await res.json();
            } catch (e) {
                outcome = { added: false, error: `Request failed (${e.message}), try again later.`, stop: true };
            }
            item.classList.remove('busy');

            if (outcome.added) {
                result.added++;
                removeItem(item);
            } else {
                result.failed++;
                showError(item, outcome.error);
            }
            if (outcome.stop) {
                result.stopped = outcome.error;
                break;
            }
        }

        // Moves the last check time and sets the summary shown after the reload
        button.textContent = 'Finishing…';
        try {
            await fetch(accept.dataset.finish, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify(result),
            });
        } finally {
            removeEventListener('beforeunload', warnBeforeLeaving);
            location.reload();
        }
    });
</script>
@endsection
