@extends('website.layout')

@section('title', 'Aluguer de carros TVDE e SLOT | Zentrum TVDE')

@push('head')
  <meta name="description" content="Aluguer de carros para TVDE, SLOT com viatura própria e apoio a motoristas em Portugal. Consulte a frota, os packs e as condições com a Zentrum.">
@endpush

@section('content')

    <x-hero />

    <section class="container pt-5" aria-labelledby="tvde-seo-title">
      <h1 class="display-5 fw-bold" id="tvde-seo-title">Aluguer de carros TVDE e SLOT com viatura própria</h1>
      <p class="lead">Se precisa de um carro para trabalhar em TVDE, consulte a <a href="{{ route('vehicle.index') }}">frota para aluguer</a>. Se já tem viatura própria, compare os <a href="{{ route('slot.show') }}">packs SLOT</a> e escolha o apoio de que precisa para gerir a atividade.</p>
      <p class="mb-0">Conheça também as opções de <a href="{{ route('ads.index') }}">publicidade em viaturas TVDE</a> e de <a href="{{ route('van-rentals.index') }}">aluguer de carrinhas para mudanças e mercadorias</a>.</p>
    </section>

    <x-tvde-offers />

    <x-services />

    <x-stats-testimonial />

    <x-fleet-faqs />

    <x-van-highlights />

    <section class="container py-5"><div class="row align-items-center g-4"><div class="col-md-6"><img loading="lazy" class="img-fluid rounded" src="{{ asset('website/assets/ads-city.webp') }}" alt="Viatura com publicidade nas portas traseiras"></div><div class="col-md-6"><span class="tvde-eyebrow">Zentrum Ads</span><h2>Publicidade em movimento.</h2><p>Uma campanha à medida da sua empresa, da seleção das viaturas à aplicação do vinil.</p><a href="{{ route('ads.index') }}#proposta" class="btn btn-primary">Pedir proposta de publicidade</a></div></div></section>
    <x-blog-news />

    <x-contact /> 

    <x-website-chat />

@endsection
