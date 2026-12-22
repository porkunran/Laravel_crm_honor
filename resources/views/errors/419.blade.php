@extends('errors.layout')
@section('title', "This page was open too long")
@section('message')
    <p>For your safety the form has expired. Open it again and resubmit.</p>
@endsection
@section('actions')
    <a href="{{ url()->previous('/') }}">Open it again</a> <a href="{{ url('/') }}">Home</a>
@endsection
