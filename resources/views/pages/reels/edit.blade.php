@extends('layouts.user-no-nav')
@section('page_title', __('Edit reel'))

@section('styles')
    {!!
        Minify::stylesheet([
            '/libs/dropzone/dist/dropzone.css',
            '/libs/@selectize/selectize/dist/css/selectize.css',
            '/libs/photoswipe/dist/photoswipe.css',
            '/libs/photoswipe/dist/default-skin/default-skin.css',
            '/css/components/sound-select.css',
            '/css/pages/reels.css',
            '/css/components/vault.css',
         ])->withFullUrl()
    !!}
@stop

@section('scripts')
    {!!
        Minify::javascript([
            '/libs/dropzone/dist/dropzone.js',
            '/libs/@selectize/selectize/dist/js/selectize.min.js',
            '/js/FileUpload.js',
            '/js/plugins/media/photoswipe.js',
            '/libs/photoswipe/dist/photoswipe-ui-default.min.js',
            '/js/media-vault.js',
            '/js/stories/sound-select.js',
            '/js/AISuggestions.js',
            '/js/reels/reels-creator.js',
        ])->withFullUrl()
    !!}
    @include('elements.ai-media.assets', ['aiMediaArea' => 'reel'])
@stop

@section('content')
    @include('elements.reels.composer')
@stop
