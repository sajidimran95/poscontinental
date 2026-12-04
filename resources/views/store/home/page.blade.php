@extends('store.layouts.store')
@section('title', $page['title'].' | '.$shop['name'])
@section('content')
@include('store.partials.page_hero', ['eyebrow' => $shop['name'], 'title' => $page['title'], 'img' => 3, 'crumbs' => [[$page['title'], null]]])
<div class="max-w-3xl mx-auto px-4 py-12">
    <div class="bg-white border border-line rounded-xl p-6 md:p-8 text-sm leading-relaxed text-black/75 whitespace-pre-line">{{ $page['body'] }}</div>
</div>
@endsection
