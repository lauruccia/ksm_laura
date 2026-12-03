@extends('layouts.panel')

@section('title', 'Controllo prima di puntare · KSM')
@section('role', 'Amministrazione')
@section('nav')@include('admin.nav')@endsection

@section('content')
    @php
        $ready = collect($rows)->filter(fn ($row) => ! $row['present']);
        $held = $ready->filter(fn ($row) => $row['location']?->shouldHold())->count();
    @endphp

    <div class="ksm-listhead">
        <h1>{{ $title }} <span class="ksm-listhead__count">{{ number_format(count($rows), 0, ',', '.') }}</span></h1>
        <span class="ksm-listhead__actions">
            <a class="ksm-btn ksm-btn--ghost ksm-btn--sm" href="{{ route('admin.domain_names.index') }}">Annulla</a>
        </span>
    </div>

    <p class="ksm-muted">
        Per ogni nome si guarda dove punta oggi il DNS, confrontandolo con i tuoi server:
        @foreach ($servers as $server)
            {{ $server['name'] }} ({{ $server['ip'] }}){{ $server['ksm'] ? ', quello di KSM' : '' }}{{ $loop->last ? '.' : ';' }}
        @endforeach
        I domini già in uso su un altro tuo server hanno "Salta" già spuntato: non vengono puntati a KSM, a meno che tu tolga la spunta.
    </p>

    @if ($unchecked > 0)
        <p class="ksm-alert">
            Controllati {{ number_format($ready->count() - $unchecked, 0, ',', '.') }} nomi su {{ number_format($ready->count(), 0, ',', '.') }}:
            i restanti {{ number_format($unchecked, 0, ',', '.') }} sono ancora da guardare.
            <a href="{{ route('admin.domain_names.point_check', ['s' => $token]) }}">Continua il controllo</a>
            (puoi anche puntarli adesso, senza controllo).
        </p>
    @endif

    <form method="POST" action="{{ route('admin.domain_names.point_confirm') }}" id="point">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <p>
            <button class="ksm-btn ksm-btn--primary" type="submit">Punta a KSM i nomi non saltati</button>
            <span class="ksm-muted">{{ $action === 'point_assign' ? 'Poi passi alle proposte di categoria.' : 'I domini nascono non attivi.' }}</span>
        </p>
    </form>

    <div class="ksm-table-wrap">
        <table class="ksm-table">
            <thead>
            <tr>
                <th>Dominio</th>
                <th>Oggi punta a</th>
                <th>Consiglio</th>
                <th>Salta</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($rows as $row)
                @php $location = $row['location']; @endphp
                <tr @class(['is-off' => $row['present']])>
                    <td>{{ $row['name'] }}</td>
                    @if ($row['present'])
                        <td colspan="3">Già presente in Domini.</td>
                    @elseif (! $location)
                        <td colspan="3" class="ksm-muted">Non ancora controllato.</td>
                    @else
                        <td>
                            <span @class(['ksm-badge', 'ksm-badge--completed' => in_array($location->state, ['libero', 'ksm']), 'ksm-badge--cancelled' => $location->state === 'mio'])>{{ $location->label() }}</span>
                            @if ($location->server && $location->state === 'mio' && $location->server['whm'])
                                <br><a href="{{ $location->server['whm'] }}" target="_blank" rel="noopener">Apri WHM</a>
                            @endif
                        </td>
                        <td>{{ $location->advice }}</td>
                        <td>
                            <input type="checkbox" name="skip[]" value="{{ $row['name'] }}" form="point" @checked($location->shouldHold()) aria-label="Salta {{ $row['name'] }}">
                        </td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
