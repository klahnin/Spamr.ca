@php
    $bannerContent = @getContent('banner.content', true)->data_values;
@endphp
<section class="banner-section banner-section--centered">
    <div class="banner-ring"></div>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-10 col-xl-8">
                <div class="banner-content text-center wow fadeInUp" data-wow-duration="1">
                    <p class="banner-content__subtitle">{{ __(@$bannerContent->title) }}</p>
                    <h1 class="banner-content__title"><span>@lang('Bad spam gets blocked')</span><span>@lang('Good spam gets you paid')</span></h1>
                    <p class="banner-content__text">{{ __(@$bannerContent->subheading) }}</p>
                    <div class="banner-content__button">
                        <a href="{{ @$bannerContent->left_button_link }}"
                            class="btn btn--gr pill">{{ __(@$bannerContent->left_button_text) }}</a>
                        <a href="{{ @$bannerContent->right_button_link }}"
                            class="btn btn-outline--base pill">{{ __(@$bannerContent->right_button_text) }}</a>
                    </div>
                    {{-- Privacy-project supporter panel removed from the public homepage.
                    <div class="privacy-projects" aria-label="@lang('Projects supported by Spamr')">
                        <p class="privacy-projects__title">@lang('Proud supporter of privacy-first projects')</p>
                        <div class="privacy-projects__grid">
                            <a class="privacy-projects__item" href="https://grapheneos.org/" target="_blank" rel="noopener noreferrer"><img src="{{ asset('assets/images/frontend/privacy-projects/grapheneos.svg') }}" alt="GrapheneOS"><span>GrapheneOS</span></a>
                            <a class="privacy-projects__item" href="https://signal.org/" target="_blank" rel="noopener noreferrer"><img src="{{ asset('assets/images/frontend/privacy-projects/signal.svg') }}" alt="Signal"><span>Signal</span></a>
                            <a class="privacy-projects__item" href="https://www.torproject.org/" target="_blank" rel="noopener noreferrer"><img src="{{ asset('assets/images/frontend/privacy-projects/torproject.svg') }}" alt="Tor Project"><span>Tor Project</span></a>
                            <a class="privacy-projects__item" href="https://brave.com/" target="_blank" rel="noopener noreferrer"><img src="{{ asset('assets/images/frontend/privacy-projects/brave.svg') }}" alt="Brave"><span>Brave</span></a>
                            <a class="privacy-projects__item" href="https://cakewallet.com/" target="_blank" rel="noopener noreferrer"><span class="privacy-projects__cake">CW</span><span>Cake Wallet</span></a>
                            <a class="privacy-projects__item" href="https://www.getmonero.org/" target="_blank" rel="noopener noreferrer"><img src="{{ asset('assets/images/frontend/privacy-projects/monero.svg') }}" alt="Monero"><span>Monero</span></a>
                            <a class="privacy-projects__item" href="https://bitcoin.org/" target="_blank" rel="noopener noreferrer"><img src="{{ asset('assets/images/frontend/privacy-projects/bitcoin.svg') }}" alt="Bitcoin"><span>Bitcoin</span></a>
                            <a class="privacy-projects__item" href="https://mullvad.net/" target="_blank" rel="noopener noreferrer"><img src="{{ asset('assets/images/frontend/privacy-projects/mullvad.svg') }}" alt="Mullvad"><span>Mullvad</span></a>
                            <a class="privacy-projects__item" href="https://proton.me/" target="_blank" rel="noopener noreferrer"><img src="{{ asset('assets/images/frontend/privacy-projects/proton.svg') }}" alt="Proton"><span>Proton</span></a>
                        </div>
                        <p class="privacy-projects__notice">@lang('Logos are trademarks of their respective owners, shown because we use and recommend these projects. No partnership or endorsement is implied.')</p>
                    </div>
                    --}}
                </div>
            </div>
        </div>
    </div>
</section>

@push('style')
    <style>
        .privacy-projects { margin: 30px auto 0; max-width: 800px; }
        .privacy-projects__title { margin: 0 0 12px; color: #2c3950; font-size: 13px; font-weight: 700; }
        .privacy-projects__grid { display: grid; grid-template-columns: repeat(9, minmax(0, 1fr)); gap: 10px; }
        .privacy-projects__item { display: flex; min-height: 75px; flex-direction: column; align-items: center; justify-content: center; gap: 6px; padding: 8px 5px; border: 1px solid #dce3ee; border-radius: 6px; background: rgba(255,255,255,.72); color: #1e293b; font-size: 10px; font-weight: 700; line-height: 1.1; text-decoration: none; transition: border-color .2s ease, box-shadow .2s ease, transform .2s ease; }
        .privacy-projects__item:hover { color: #ef5b12; border-color: #ef5b12; box-shadow: 0 7px 18px rgba(34, 49, 71, .1); transform: translateY(-2px); }
        .privacy-projects__item img { width: 27px; height: 27px; object-fit: contain; }
        .privacy-projects__cake { display: grid; width: 27px; height: 27px; place-items: center; border-radius: 50%; background: #1e293b; color: #fff; font-size: 10px; font-weight: 800; }
        .privacy-projects__notice { margin: 10px auto 0; max-width: 620px; color: #718096; font-size: 10px; line-height: 1.45; }
        @media (max-width: 767px) { .privacy-projects__grid { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        @media (max-width: 420px) { .privacy-projects__grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    </style>
@endpush
