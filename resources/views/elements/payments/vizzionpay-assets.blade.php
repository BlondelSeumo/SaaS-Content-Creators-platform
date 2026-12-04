{{-- Pix card assets for pages with the checkout dialog, which shows the Pix step in place. Loaded only while VizzionPay
     takes one-time payments; the wallet deposit tab and the Pix page load their own. --}}
@if(\App\Services\Payments\VizzionPayPayments::isAvailable())
    {!! Minify::stylesheet(['/css/pages/payments/vizzionpay.css'])->withFullUrl() !!}
    {!! Minify::javascript(['/libs/easyqrcodejs/dist/easy.qrcode.min.js', '/js/pages/payments/vizzionpay.js'])->withFullUrl() !!}
@endif
