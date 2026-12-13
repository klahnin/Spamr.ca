@extends('Template::layouts.frontend')
@section('content')
    <div class="policy-breadcrumb py-60">
        <div class="container">
            <h3 class="title m-0">{{ __($pageTitle) }}</h3>
        </div>
    </div>
    <section class="py-60 policy-section">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-10 col-xl-9">
                    <div class="policy-document">
                        @php
                            echo $policy->data_values->details;
                        @endphp
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection

@push('style')
    <style>
        .policy-breadcrumb { background-color: #f8f8fb; text-align: center; }
        .policy-document { color: #5d6879; font-size: 15px; line-height: 1.8; }
        .policy-document > :first-child { margin-top: 0; }
        .policy-document h5 { margin: 44px 0 14px; color: #24324a; font-size: 20px; font-weight: 700; line-height: 1.35; }
        .policy-document h6 { margin: 28px 0 8px; color: #33435e; font-size: 16px; font-weight: 700; }
        .policy-document p { margin-bottom: 18px; }
        .policy-document ul, .policy-document ol { margin: 0 0 24px; padding-left: 24px; }
        .policy-document li { margin-bottom: 10px; padding-left: 4px; }
        .policy-document a { color: hsl(var(--base)); font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }
        @media (max-width: 575px) {
            .policy-document { font-size: 14px; line-height: 1.75; }
            .policy-document h5 { margin-top: 36px; font-size: 18px; }
        }
    </style>
@endpush
