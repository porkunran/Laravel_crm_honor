@extends('errors.layout')
@section('title', "Something went wrong on our side")
@section('message')
    <p>Your saved data is safe and the problem has been recorded. Try again in a moment.</p>
    <p class="ref">Reference: {{ app(\App\Domain\Support\RequestReference::class)->value() }}</p>
@endsection
@section('actions')
    <a href="{{ url()->current() }}">Try again</a> <a href="{{ url('/') }}">Home</a>
@endsection
