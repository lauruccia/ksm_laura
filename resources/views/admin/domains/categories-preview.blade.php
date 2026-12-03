@extends('layouts.panel')

@section('title', 'Anteprima categorie · KSM')
@section('role', 'Amministrazione')
@section('nav')@include('admin.nav')@endsection

@section('content')
    @php
        $problems = count($rows) - $applicable;
    @endphp

    <div class="ksm-listhead">
        <h1>{{ $title }} <span class="ksm-listhead__count">{{ number_format(count($rows), 0, ',', '.') }}</span></h1>
        <span class="ksm-listhead__actions">
            <a class="ksm-btn ksm-btn--ghost ksm-btn--sm" href="{{ route('admin.domains.categories') }}">Indietro</a>
        </span>
    </div>

    <p class="ksm-muted">
        <strong>{{ number_format($applicable, 0, ',', '.') }}</strong> {{ $applicable === 1 ? 'riga si può applicare' : 'righe si possono applicare' }};
        <strong>{{ number_format($problems, 0, ',', '.') }}</strong> {{ $problems === 1 ? 'ha un problema e verrà saltata' : 'hanno un problema e verranno saltate' }}.
        Spunta "Salta" per le righe che non vuoi toccare. Per correggere le proposte in massa, scarica il CSV, sistemalo in un foglio e ricaricalo.
    </p>

    <form method="POST" action="{{ route('admin.domains.categories.apply') }}" id="apply">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <p>
            <button class="ksm-btn ksm-btn--primary" type="submit" @disabled($applicable === 0)>Applica a {{ number_format($applicable, 0, ',', '.') }} domini</button>
            <button class="ksm-btn ksm-btn--ghost" type="submit" formaction="{{ route('admin.domains.categories.export') }}">Scarica il CSV</button>
            <label style="margin-left: 12px;"><input type="checkbox" name="activate" value="1" checked> Accendi anche i domini che dopo questo hanno una categoria o un luogo</label>
        </p>
    </form>

    <div class="ksm-table-wrap">
        <table class="ksm-table">
            <thead>
            <tr>
                <th>Dominio</th>
                <th>Categorie aziende</th>
                <th>Categorie prodotti</th>
                <th>Luogo</th>
                <th>Esito</th>
                <th>Salta</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($rows as $row)
                @php $ok = \App\Support\Domains\CategoryAssignment::applicable($row); @endphp
                <tr @class(['is-off' => ! $ok])>
                    <td>{{ $row['domain'] }}</td>
                    <td>{{ $assignment->names('company', $row['company']) ?: '—' }}</td>
                    <td>{{ $assignment->names('product', $row['product']) ?: '—' }}</td>
                    <td>{{ $row['place'] ?? '—' }}</td>
                    <td>
                        @if ($ok)
                            <span class="ksm-badge ksm-badge--completed">{{ $row['note'] }}</span>
                        @else
                            <span class="ksm-badge ksm-badge--cancelled">{{ implode('; ', $row['errors']) }}</span>
                        @endif
                    </td>
                    <td>
                        @if ($ok)
                            <input type="checkbox" name="skip[]" value="{{ $row['id'] }}" form="apply" aria-label="Salta {{ $row['domain'] }}">
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
