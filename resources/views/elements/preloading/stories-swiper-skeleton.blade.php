{{-- Stories swiper skeleton --}}
@php($limit = $limit ?? 8)

<div class="stories-swiper-skeleton overflow-hidden" aria-hidden="true">
    @for ($i = 0; $i < $limit; $i++)
        <div class="stories-swiper-skeleton__item d-flex flex-column align-items-center">
            <div class="stories-swiper-skeleton__ring rounded-pill d-flex align-items-center justify-content-center">
                <div class="stories-swiper-skeleton__avatar w-100 h-100 rounded-pill"></div>
            </div>

            <div class="stories-swiper-skeleton__name mt-1">
                <div class="stories-swiper-skeleton__line rounded-2"></div>
            </div>
        </div>
    @endfor
</div>

@include('elements.verified-svg-store')
