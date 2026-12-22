@extends('errors.layout')
@section('title', "We can't find that page")
@section('message')
    <p>The link may be old, or the record may have been removed.</p>
@endsection
@section('actions')
    <a href="{{ url('/') }}">Home</a>
@endsection
