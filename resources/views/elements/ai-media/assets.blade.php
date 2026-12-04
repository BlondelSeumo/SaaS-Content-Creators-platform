@if(AiMediaHelper::canOpen($aiMediaArea))
    {!! Minify::stylesheet(['/css/components/ai-media.css'])->withFullUrl() !!}
    {!! Minify::javascript(['/js/ai-media-generator.js'])->withFullUrl() !!}
@endif
