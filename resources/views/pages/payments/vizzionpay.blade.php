@extends('layouts.user-no-nav')

@section('page_title', __('Pay with Pix'))

@section('styles')
    {!! Minify::stylesheet(['/css/pages/payments/vizzionpay.css'])->withFullUrl() !!}
@stop

@section('scripts')
    {!! Minify::javascript(['/libs/easyqrcodejs/dist/easy.qrcode.min.js', '/js/pages/payments/vizzionpay.js'])->withFullUrl() !!}
@stop

@section('content')
    <div class="min-vh-100 border-end px-0">
        <div class="pt-4 px-3 pb-3 border-bottom">
            <h1 class="h5 text-truncate fw-bold text-dark-r mb-0">{{ __('Pay with Pix') }}</h1>
        </div>

        <div class="px-3 py-4">
            <div class="pix-payment-card rounded-4 mx-auto">
                @include('elements.payments.vizzionpay-card')
            </div>
        </div>
    </div>
@stop
