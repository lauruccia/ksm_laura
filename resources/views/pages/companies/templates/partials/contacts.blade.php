<section class="cp-section cp-contact" aria-labelledby="recapiti-titolo">
    <aside class="cp-contact__information">
        <p class="cp-eyebrow">Un contatto diretto</p><h2 id="recapiti-titolo">Parliamo delle tue esigenze.</h2>
        <ul class="cp-contact-list">
            @if ($address)<li>{{ $address }}@if ($place)<br>{{ $place }}@endif</li>@elseif ($place)<li>{{ $place }}</li>@endif
            @if ($phone)<li><a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}">{{ $phone }}</a></li>@endif
            @if ($email)<li><a href="mailto:{{ $email }}">{{ $email }}</a></li>@endif
            @if ($websiteUrl)<li><a href="{{ $websiteUrl }}" target="_blank" rel="noopener nofollow">{{ preg_replace('#^https?://#i', '', rtrim($websiteUrl, '/')) }}</a></li>@endif
        </ul>
        @if ($hours)
            <div id="orari" class="cp-hours"><h3>Orari di apertura</h3><table><tbody>
                @foreach (\App\Support\WorkingHours::DAYS as $day => $label)
                    <tr @class(['is-today' => $day === $status['day']])><th scope="row">{{ $label }}</th><td>{{ isset($hours[$day]) ? $hours[$day]['start'].' – '.$hours[$day]['end'] : 'Chiuso' }}</td></tr>
                @endforeach
            </tbody></table></div>
        @endif
    </aside>
    @if ($email)
        <div id="contatti" class="cp-contact__form"><h2>Scrivi a {{ $company->name }}</h2>
            <form method="POST" action="{{ route('companies.contact', $company->slug) }}" data-company-contact>
                @csrf <x-contact-guard />
                <fieldset @disabled($isPreview)><div class="cp-form-grid">
                    <div class="ksm-field"><label class="ksm-label" for="contatto-nome">Nome</label><input class="ksm-input" id="contatto-nome" name="name" value="{{ old('name') }}" required maxlength="255" autocomplete="name"></div>
                    <div class="ksm-field"><label class="ksm-label" for="contatto-email">Email</label><input class="ksm-input" id="contatto-email" name="email" type="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email"></div>
                    <div class="ksm-field"><label class="ksm-label" for="contatto-telefono">Telefono</label><input class="ksm-input" id="contatto-telefono" name="phone" value="{{ old('phone') }}" maxlength="50" autocomplete="tel"></div>
                    <div class="ksm-field"><label class="ksm-label" for="contatto-oggetto">Oggetto</label><input class="ksm-input" id="contatto-oggetto" name="subject" value="{{ old('subject') }}" maxlength="255"></div>
                    <div class="ksm-field cp-form-wide"><label class="ksm-label" for="contatto-messaggio">Messaggio</label><textarea class="ksm-textarea" id="contatto-messaggio" name="message" rows="5" required maxlength="5000">{{ old('message') }}</textarea></div>
                </div><button class="cp-button cp-button--primary" type="submit">Invia messaggio</button></fieldset>
                @foreach (['name', 'email', 'phone', 'subject', 'message'] as $field)@error($field)<p class="ksm-error">{{ $message }}</p>@enderror @endforeach
            </form>
        </div>
    @endif
</section>
@if ($hasMap)
    <section class="cp-section cp-map" id="dove-siamo"><h2>Dove siamo</h2>
        <div class="cp-map__canvas" data-company-map data-lat="{{ (float) $company->latitude }}" data-lng="{{ (float) $company->longitude }}" data-name="{{ $company->name }}" data-tiles="{{ config('ksm.maps.tiles') }}" data-attribution="{{ config('ksm.maps.attribution') }}"></div>
        <a class="cp-text-link" href="https://www.openstreetmap.org/directions?route=%3B{{ urlencode((float) $company->latitude.','.(float) $company->longitude) }}" target="_blank" rel="noopener">Indicazioni stradali</a>
    </section>
@endif
