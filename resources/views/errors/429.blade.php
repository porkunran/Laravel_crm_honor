@extends('errors.layout')
@section('title', "Too many attempts")
@section('message')
    <p>Wait a minute, then try again.</p>
@endsection
@section('actions')
    <a href="{{ url()->current() }}">Try again</a>
@endsection
