@php
    $latestResponse = $req->latestResponse;

    // Build the agency-list preview from the latest response's actual content.
    // Modern responses store text in structured components, while older records
    // may still use the legacy response_text/response/answer columns.
    $latestResponsePreview = '';
    if ($latestResponse) {
        $latestResponsePreview = collect([
            $latestResponse->response_text ?? null,
            $latestResponse->response ?? null,
            $req->answer ?? null,
        ])->map(fn ($content) => trim(strip_tags((string) $content)))
            ->first(fn ($content) => $content !== '') ?? '';

        if ($latestResponsePreview === '') {
            $latestResponsePreview = ($latestResponse->components ?? collect())
                ->where('type', 'text')
                ->pluck('content')
                ->map(fn ($content) => trim(strip_tags((string) $content)))
                ->filter(fn ($content) => $content !== '')
                ->implode(' ');
        }

        if ($latestResponsePreview === '') {
            $hasAttachment = ($latestResponse->components ?? collect())
                ->contains(fn ($component) => in_array($component->type, ['image', 'file', 'qr_code'], true));
            $latestResponsePreview = $hasAttachment ? 'Agency sent an attachment' : '';
        }
    }

    $agencyPreview = $req->trashed()
        ? 'Ticket moved to trash by administration'
        : ($latestResponsePreview !== '' ? $latestResponsePreview : (string) $req->question);

    // Keep the historical response loop expression simple for Blade's compiler.
    $historicalResponses = ($req->responses ?? collect([$latestResponse]))
        ->sortBy(function ($response) {
            return $response->forwarded_at ?? $response->created_at;
        });
    $displayStatus = $req->trashed() ? 'trashed' : $req->status;

    $statusLabels = [
        'pending' => 'Waiting for response',
        'awaiting_confirmation' => 'Response available',
        'needs_follow_up' => 'Follow-up needed',
        'answered' => 'Resolved',
        'trashed' => 'Trashed by administration',
    ];

    $statusIcons = [
        'pending' => 'ph-clock',
        'awaiting_confirmation' => 'ph-question',
        'needs_follow_up' => 'ph-arrow-counter-clockwise',
        'answered' => 'ph-check',
        'trashed' => 'ph-trash',
    ];
@endphp

<article
    class="inquiry-card {{ $req->trashed() ? 'is-trashed' : '' }}"
    data-id="{{ $req->id }}"
    data-agency-id="{{ $req->agency_id }}"
    data-agency-search="{{ trim((string) (optional($req->agency)->agency_abbreviation ?? '') . ' ' . (optional($req->agency)->agency_name ?? '')) }}"
    data-agency-abbreviation="{{ optional($req->agency)->agency_abbreviation ?? '' }}"
    data-agency-name="{{ optional($req->agency)->agency_name ?? '' }}"
    data-status="{{ $displayStatus }}"
    data-answer-seen="{{ $req->answer_seen_at ? '1' : '0' }}"
    data-latest-response-id="{{ $latestResponse?->id ?? '' }}"
    data-updated-at="{{ $req->updated_at?->toISOString() }}"
>
    <button
        type="button"
        class="inquiry-toggle"
        aria-expanded="false"
        aria-controls="inquiry-details-{{ $req->id }}"
    >
        <div class="inquiry-summary">
            <div class="messenger-avatar" aria-hidden="true">
                @if ($req->agency && $req->agency->agency_image)
                    <img src="{{ asset('storage/' . ltrim($req->agency->agency_image, '/')) }}" alt="" loading="lazy">
                    <x-image-placeholder type="agency" class="messenger-avatar-fallback" :hidden="true" />
                @else
                    <x-image-placeholder type="agency" class="messenger-avatar-fallback" />
                @endif
            </div>
            <div class="messenger-row-copy">
                <div class="messenger-row-heading">
                    <span class="messenger-agency-name">{{ optional($req->agency)->agency_abbreviation ?: (optional($req->agency)->agency_name ?? 'Agency') }}</span>
                    <time class="messenger-row-time" datetime="{{ optional($req->trashed() ? $req->created_at : ($req->answered_at ?: $req->updated_at ?: $req->created_at))->toISOString() }}">{{ optional($req->trashed() ? $req->created_at : ($req->answered_at ?: $req->updated_at ?: $req->created_at))->format('M j') }}</time>
                </div>
                <p class="messenger-row-preview">{{ \Illuminate\Support\Str::limit($agencyPreview, 54) }}</p>
                <div class="messenger-row-meta">
                    <span class="inquiry-status-badge {{ $displayStatus }}">{{ $statusLabels[$displayStatus] ?? ucfirst(str_replace('_', ' ', $displayStatus)) }}</span>
                    <span class="inquiry-id">#{{ $req->id }}</span>
                </div>
            </div>
            <div class="inquiry-card-topline messenger-legacy-topline">

                <span class="inquiry-id">
                    #{{ $req->id }}
                </span>

                <span class="inquiry-status-badge {{ $displayStatus }}">
                    <i
                        class="ph-light {{ $statusIcons[$displayStatus] ?? 'ph-clock' }}"
                        aria-hidden="true"
                    ></i>

                    {{ $statusLabels[$displayStatus] ?? ucfirst(str_replace('_', ' ', $displayStatus)) }}
                </span>

                @if (
                    !$req->trashed() &&
                    (
                        ($req->status === 'awaiting_confirmation' && is_null($req->answer_seen_at)) ||
                        ($req->status === 'answered' && is_null($req->answer_seen_at))
                    )
                )
                    <span
                        class="inquiry-unread-badge"
                        data-unread-response
                        data-unread-type="response"
                        title="New response"
                        aria-label="New response"
                    >
                        New
                    </span>
                @endif

                @if ($req->created_at)
                    <time
                        datetime="{{ $req->created_at->toISOString() }}"
                        class="inquiry-date"
                    >
                        {{ $req->created_at->format('M d, Y') }}
                    </time>
                @endif

            </div>

            <div class="inquiry-card-content">

                <p class="inquiry-question">
                    {{ $req->question }}
                </p>

                @if ($req->agency)
                    <span class="inquiry-agency">
                        <i class="ph-light ph-buildings" aria-hidden="true"></i>
                        {{ $req->agency->agency_name }}
                    </span>
                @endif

            </div>

        </div>

        <span class="inquiry-chevron" aria-hidden="true">
            <i class="ph-light ph-caret-down"></i>
        </span>
    </button>


    <div
        id="inquiry-details-{{ $req->id }}"
        class="inquiry-details"
        hidden
        aria-hidden="true"
    >
        <div class="inquiry-details-inner">

            <section class="inquiry-question-full" @if($req->trashed()) hidden @endif>

                <div class="inquiry-detail-heading">
                    <i class="ph-light ph-quotes" aria-hidden="true"></i>
                    <span>Your Question</span>
                </div>

                <p>
                    {{ $req->question }}
                </p>

            </section>

            @php
    $reopenMessageRendered = false;
@endphp
            @if ($req->trashed())

                @if ($req->trash_reason)
                    <p class="inquiry-trash-reason">
                        <strong>Reason from administration:</strong>
                        {{ $req->trash_reason }}
                    </p>
                @endif

            @elseif ($latestResponse)

                @foreach ($historicalResponses as $historicalResponse)
                    @php
                        $responseTimestamp = $historicalResponse->forwarded_at ?? $historicalResponse->created_at;
                        $shouldRenderReopenMessage = !$reopenMessageRendered
                            && !$req->trashed()
                            && filled(trim((string) $req->reopen_message))
                            && (
                                ($req->reopen_message_at && $responseTimestamp >= $req->reopen_message_at)
                                || (
                                    !$req->reopen_message_at
                                    && in_array($req->status, ['awaiting_confirmation', 'answered'], true)
                                    && (string) $historicalResponse->id === (string) optional($latestResponse)->id
                                )
                            );
                    @endphp
                    @if ($shouldRenderReopenMessage)
                        <section class="citizen-follow-up citizen-reopen-message" aria-label="Your ticket reopening message">
                            <div class="citizen-follow-up-header">
                                <span><i class="ph-light ph-chat-circle-text" aria-hidden="true"></i> Your follow-up · Ticket reopened</span>
                                @if ($req->reopen_message_at)<time datetime="{{ $req->reopen_message_at->toISOString() }}">{{ $req->reopen_message_at->format('M d, Y · g:i A') }}</time>@endif
                            </div>
                            <p>{{ $req->reopen_message }}</p>
                        </section>
                        @php
                            $reopenMessageRendered = true;
                        @endphp
                    @endif
                <section class="official-response" data-response-id="{{ $historicalResponse->id }}">

                    <div class="official-response-header">

                        <div class="official-response-title">

                            <i
                                class="ph-light ph-check-circle"
                                aria-hidden="true"
                            ></i>

                            <span>Official Response</span>

                        </div>

                        @if ($historicalResponse->forwarded_at)
                            <time
                                datetime="{{ $historicalResponse->forwarded_at->toISOString() }}"
                                class="response-date"
                            >
                                {{ $historicalResponse->forwarded_at->format('M d, Y') }}
                            </time>
                        @endif

                    </div>


                    @php
                        $isLatestHistoricalResponse = (string) $historicalResponse->id === (string) optional($latestResponse)->id;
                        $responseImages = $historicalResponse->components->where('type', 'image')->filter(fn ($component) => filled($component->attachment_url));
                        $responseTexts = $historicalResponse->components->where('type', 'text')->filter(fn ($component) => filled(trim((string) $component->content)));
                        $responseFiles = $historicalResponse->components->where('type', 'file')->filter(fn ($component) => filled($component->attachment_url));
                        $responseLinks = $historicalResponse->components->where('type', 'link')->filter(function ($component) {
                            $scheme = strtolower((string) parse_url((string) $component->content, PHP_URL_SCHEME));
                            return in_array($scheme, ['http', 'https'], true);
                        });
                        $responseQrCodes = $historicalResponse->components->where('type', 'qr_code')->filter(function ($component) {
                            $scheme = strtolower((string) parse_url((string) $component->content, PHP_URL_SCHEME));
                            return in_array($scheme, ['http', 'https'], true);
                        });
                        $hasLegacyResponseImage = $isLatestHistoricalResponse && !empty($req->answer_image_url);
                    @endphp

                    <div class="response-components">
                        {{-- The written answer is intentionally the first and most prominent part of the response. --}}
                        @if ($responseTexts->isNotEmpty())
                            <section class="response-message" aria-label="Agency message">
                                <div class="response-message-content">
                                    @foreach ($responseTexts as $component)
                                        <p>{{ $component->content }}</p>
                                    @endforeach
                                </div>
                            </section>
                        @endif

                        {{-- Legacy answer_image and structured image components share one horizontal gallery. --}}
                        @if ($hasLegacyResponseImage || $responseImages->isNotEmpty())
                            <section class="response-attachment-section response-images-section" aria-label="Attached images">
                                <div class="response-section-heading">
                                    <span>Images</span>
                                    <span class="response-section-count">{{ $responseImages->count() + ($hasLegacyResponseImage ? 1 : 0) }}</span>
                                </div>
                                <div class="response-image-gallery" role="group" aria-label="Response images">
                                    @if ($hasLegacyResponseImage)
                                        <div class="response-component response-component-image">
                                            <button type="button" class="response-image-trigger" data-image-url="{{ $req->answer_image_url }}" aria-label="View attached ticket response image">
                                                <img src="{{ $req->answer_image_url }}" alt="Agency response attachment" loading="lazy">
                                                <x-image-placeholder type="image" :hidden="true" />
                                            </button>
                                        </div>
                                    @endif
                                    @foreach ($responseImages as $component)
                                        <div class="response-component response-component-image">
                                            <button type="button" class="response-image-trigger" data-image-url="{{ $component->attachment_url }}" aria-label="View response image">
                                                <img src="{{ $component->attachment_url }}" alt="Agency response attachment" loading="lazy">
                                                <x-image-placeholder type="image" :hidden="true" />
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            </section>
                        @endif

                        @if ($responseFiles->isNotEmpty())
                            <section class="response-attachment-section" aria-label="Attached documents">
                                <div class="response-section-heading">
                                    <span>Documents</span>
                                    <span class="response-section-count">{{ $responseFiles->count() }}</span>
                                </div>
                                <div class="response-attachment-links">
                                    @foreach ($responseFiles as $component)
                                        <a class="response-resource-card is-file" href="{{ $component->attachment_url }}" download aria-label="Download {{ $component->label ?: 'attachment' }}">
                                            <span class="response-resource-icon"><i class="ph-light ph-file-arrow-down" aria-hidden="true"></i></span>
                                            <span class="response-resource-copy">
                                                <span class="response-resource-title">{{ $component->label ?: 'Download attachment' }}</span>
                                                <span class="response-resource-detail">File attachment</span>
                                            </span>
                                            <i class="ph-light ph-download-simple response-resource-action" aria-hidden="true"></i>
                                        </a>
                                    @endforeach
                                </div>
                            </section>
                        @endif

                        @if ($responseLinks->isNotEmpty())
                            <section class="response-attachment-section" aria-label="Related links">
                                <div class="response-section-heading">
                                    <span>Related links</span>
                                    <span class="response-section-count">{{ $responseLinks->count() }}</span>
                                </div>
                                <div class="response-attachment-links">
                                    @foreach ($responseLinks as $component)
                                        <a class="response-resource-card is-link" href="{{ $component->content }}" target="_blank" rel="noopener noreferrer" aria-label="Open {{ $component->label ?: $component->content }}">
                                            <span class="response-resource-icon"><i class="ph-light ph-globe" aria-hidden="true"></i></span>
                                            <span class="response-resource-copy">
                                                <span class="response-resource-title">{{ $component->label ?: $component->content }}</span>
                                                <span class="response-resource-detail">{{ parse_url($component->content, PHP_URL_HOST) ?: $component->content }}</span>
                                            </span>
                                            <i class="ph-light ph-arrow-up-right response-resource-action" aria-hidden="true"></i>
                                        </a>
                                    @endforeach
                                </div>
                            </section>
                        @endif

                        @if ($responseQrCodes->isNotEmpty())
                            <section class="response-attachment-section response-qr-section" aria-label="QR codes">
                                <div class="response-section-heading">
                                    <span>QR codes</span>
                                    <span class="response-section-count">{{ $responseQrCodes->count() }}</span>
                                </div>
                                <div class="response-qr-list">
                                    @foreach ($responseQrCodes as $component)
                                        <button type="button" class="response-resource-card is-qr response-qr-trigger"
                                            data-qr-value="{{ $component->content }}"
                                            data-qr-label="{{ $component->label ?: 'QR code' }}"
                                            aria-label="Reveal QR code: {{ $component->label ?: 'QR code' }}">
                                            <span class="response-resource-icon"><i class="ph-light ph-qr-code" aria-hidden="true"></i></span>
                                            <span class="response-resource-copy">
                                                <span class="response-resource-title">{{ $component->label ?: 'QR code' }}</span>
                                                <span class="response-resource-detail">QR code attachment · View code</span>
                                            </span>
                                            <i class="ph-light ph-chevron-right response-resource-action" aria-hidden="true"></i>
                                        </button>
                                    @endforeach
                                </div>
                            </section>
                        @endif
                    </div>

                </section>
                    @if ($historicalResponse->follow_up_reason)
                        <section class="citizen-follow-up" data-follow-up-response-id="{{ $historicalResponse->id }}" aria-label="Your follow-up message">
                            <div class="citizen-follow-up-header">
                                <span><i class="ph-light ph-chat-circle-text" aria-hidden="true"></i> Your follow-up</span>
                                @if ($historicalResponse->responded_at)
                                    <time datetime="{{ $historicalResponse->responded_at->toISOString() }}">{{ $historicalResponse->responded_at->format('M d, Y · g:i A') }}</time>
                                @endif
                            </div>
                            <p>{{ $historicalResponse->follow_up_reason }}</p>
                        </section>
                    @endif

                    {{-- Attach the satisfaction prompt to the newest official response,
                         rather than leaving it detached at the bottom of the ticket. --}}
                    @if ((string) $historicalResponse->id === (string) optional($latestResponse)->id && $req->status === 'awaiting_confirmation')
                        @include(
                            'public_user.my-inquiries.components.response-confirmation',
                            ['req' => $req]
                        )
                    @endif
                @endforeach

            @else

                <section class="inquiry-pending-message">

                    <div class="inquiry-pending-icon" aria-hidden="true">
                        <i class="ph-light ph-clock"></i>
                    </div>

                    <div>
                        <strong>Waiting for an official response</strong>

                        <p>
                            The office has not submitted a response to this inquiry yet.
                        </p>
                    </div>

                </section>

            @endif

            @if (!$reopenMessageRendered && !$req->trashed() && filled(trim((string) $req->reopen_message)))
                <section class="citizen-follow-up citizen-reopen-message" aria-label="Your ticket reopening message">
                    <div class="citizen-follow-up-header">
                        <span><i class="ph-light ph-chat-circle-text" aria-hidden="true"></i> Your follow-up · Ticket reopened</span>
                        @if ($req->reopen_message_at)<time datetime="{{ $req->reopen_message_at->toISOString() }}">{{ $req->reopen_message_at->format('M d, Y · g:i A') }}</time>@endif
                    </div>
                    <p>{{ $req->reopen_message }}</p>
                </section>
            @endif

        </div>
    </div>
</article>
