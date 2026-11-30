@extends('emails.layout')

@section('subject', $emailSubject)

@section('content')
    <h1>{{ $emailSubject }}</h1>

    {{-- One <p> per line, styled inline: see MaintenanceNotice::bodyParagraphs()
         for why Outlook needs it this way. --}}
    <div style="margin:16px 0 22px;">
        @foreach ($paragraphs as $lines)
            @foreach ($lines as $line)
                <p style="margin:0 0 {{ $loop->last && ! $loop->parent->last ? '14px' : '0' }} 0; text-align:justify; color:#312b2c; font-family:'Plus Jakarta Sans','Segoe UI',Arial,sans-serif; font-size:15px; line-height:1.6;">{{ $line }}</p>
            @endforeach
        @endforeach
    </div>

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
