<section class="cp-section cp-reviews" id="recensioni" aria-labelledby="recensioni-titolo"><h2 id="recensioni-titolo">Recensioni</h2>
    @if ($company->reviews_count)
        <div class="cp-review-score"><strong>{{ number_format((float) $company->reviews_avg_rating, 1, ',', '') }}</strong><x-rating :value="$company->reviews_avg_rating" /><span>{{ $company->reviews_count }} recensioni</span></div>
        <div class="cp-review-list">@foreach ($reviews as $review)<article><header><strong>{{ $review->name }}</strong><time datetime="{{ $review->created_at?->toDateString() }}">{{ $review->created_at?->format('d/m/Y') }}</time></header><x-rating :value="$review->rating" /><p>{{ $review->comment }}</p></article>@endforeach</div>
    @else
        <p>Non ci sono ancora recensioni. Racconta la tua esperienza.</p>
    @endif
    <details class="cp-review-write"><summary>Lascia una recensione</summary>
        <form method="POST" action="{{ route('companies.reviews.store', $company->slug) }}">@csrf
            <fieldset @disabled($isPreview)><div class="cp-form-grid">
                <div class="ksm-field"><label class="ksm-label" for="recensione-nome">Nome</label><input class="ksm-input" id="recensione-nome" name="name" value="{{ old('name') }}" required maxlength="255"></div>
                <div class="ksm-field"><label class="ksm-label" for="recensione-voto">Voto</label><select class="ksm-select" id="recensione-voto" name="rating" required>@for ($i = 5; $i >= 1; $i--)<option value="{{ $i }}" @selected((int) old('rating', 5) === $i)>{{ $i }}</option>@endfor</select></div>
                <div class="ksm-field cp-form-wide"><label class="ksm-label" for="recensione-commento">La tua esperienza</label><textarea class="ksm-textarea" id="recensione-commento" name="comment" required rows="4" maxlength="5000">{{ old('comment') }}</textarea></div>
            </div><button class="cp-button cp-button--primary" type="submit">Pubblica recensione</button></fieldset>
            @error('comment')<p class="ksm-error">{{ $message }}</p>@enderror
            @error('rating')<p class="ksm-error">{{ $message }}</p>@enderror
        </form>
    </details>
</section>
