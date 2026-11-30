@extends('emails.layout')

@section('subject', $emailSubject)

@section('content')
    <h1>{{ $emailSubject }}</h1>
    <div class="lede" style="white-space:pre-line;">{{ $emailBody }}</div>

    @if ($active)
        <span class="pill pill--rejected">Maintenance active</span>
    @else
        <span class="pill pill--approved">Bookings open</span>
    @endif

    {{-- Own line under the pill; .pill and .btn already carry the spacing. --}}
    <div>
        <a class="btn" href="{{ route('admin.dashboard') }}">Open admin panel</a>
    </div>
@endsection
