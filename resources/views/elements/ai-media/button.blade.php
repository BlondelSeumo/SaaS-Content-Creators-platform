@if(AiMediaHelper::canOpen($aiMediaArea))
    {{-- A short label beside Upload and Vault; the full name stays in the tooltip. Menus pass the full label. --}}
    <button type="button" class="{{ $aiMediaButtonClass ?? 'form-action-link' }} ai-media-open" data-ai-media-area="{{ $aiMediaArea }}" title="{{ AiMediaHelper::canCreate($aiMediaArea) ? __('Generate media') : __('Generated media') }}" aria-haspopup="dialog" aria-controls="ai-media-dialog">
        @unless($aiMediaTextOnly ?? false)
            @include('elements.icon', ['icon' => 'sparkles-outline', 'variant' => 'medium', 'centered' => true])
        @endunless
        <span>{{ AiMediaHelper::canCreate($aiMediaArea) ? __($aiMediaButtonLabel ?? 'Generate') : __('Generated media') }}</span>
    </button>
@endif
