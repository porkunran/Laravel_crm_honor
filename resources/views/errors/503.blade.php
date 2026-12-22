@extends('errors.layout')
@section('title', "We'll be back in a few minutes")
@section('message')
    <p>The CRM is being updated. Your saved data is safe.</p>
    <p class="ref">Reference: {{ app(\App\Domain\Support\RequestReference::class)->value() }}</p>
@endsection
@section('actions')
    <a href="{{ url()->current() }}">Try again</a>
@endsection
