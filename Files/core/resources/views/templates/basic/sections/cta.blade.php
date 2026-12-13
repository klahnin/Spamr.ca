@php
    $ctaContent = @getContent('cta.content', true)->data_values;
    $ctaElements = @getContent('cta.element', orderById: true);
@endphp

@push('style')
    <style>
        /* Crop the wide phone artwork inside the CTA panel and anchor it on its lower edge. */
        .cta-wrapper {
            overflow: hidden;
        }

        .cta-thumb {
            align-items: flex-end;
            display: flex;
            height: 420px;
            justify-content: center;
            margin-bottom: 0;
        }

        .cta-thumb img {
            max-width: none;
            transform: translateY(52px);
            width: 165%;
        }

        .apk-download-link {
            display: block;
            max-width: 240px;
        }

        .apk-download-link img {
            display: block;
            width: 100%;
        }

        .cta-copy p + p {
            margin-top: 12px;
        }
    </style>
@endpush

<section class="cta-section my-120" id="app">
    <div class="container">
        <div class="cta-wrapper">
            <div class="row align-items-center justify-content-between gy-4">
                <div class="col-lg-6">
                    <div class="cta-content wow fadeInLeft" data-wow-duration="1">
                        <div class="section-heading style-left cta-copy">
                            <p class="section-heading__desc">Spamr gives businesses the tools to run transparent, high-performance SMS campaigns through their own connected devices and verified sender identities.</p>
                            <p class="section-heading__desc">Build opt-in contact lists, launch targeted campaigns, monitor delivery and engagement, and keep a clear record of consent with that all from one platform. No anonymous blasting, no hidden practices: just direct communication built for legitimate businesses and accountable growth.</p>
                        </div>

                        <div class="cta-download-wrapper wow fadeInRight" data-wow-duration="1">
                            <a href="{{ apkUrl() }}" download class="apk-download-link">
                                <img src="{{ asset('assets/images/android-apk-download.png') }}" alt="Download Android APK">
                            </a>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5 d-none d-lg-block">
                    <div class="cta-thumb wow fadeInRight" data-wow-duration="1">
                        <img src="{{ frontendImage('cta', @$ctaContent->cta_image, '800x800') }}" alt="image">
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
