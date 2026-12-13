@extends('Template::layouts.frontend')
@section('content')
    @include('Template::sections.banner')

    @if (isset($sections->secs) && $sections->secs != null)
        @foreach (json_decode($sections->secs) as $sec)
            @continue(in_array($sec, ['about', 'api_integration', 'brands', 'faq', 'testimonial', 'blog', 'subscribe']))
            @include('Template::sections.' . $sec)
        @endforeach
    @endif
@endsection
