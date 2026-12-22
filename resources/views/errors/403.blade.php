@extends('errors.layout')
@section('title', "You don't have access to this page")
@section('message')
    <p>An admin can give you access if you need it.</p>
@endsection
@section('actions')
    <a href="{{ url('/') }}">Home</a>
@endsection
