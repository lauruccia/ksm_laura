@switch($template)
    @case('metodo') @case('motore') @case('circuito')
        <div class="cp-expertise" data-company-tabs>
            <nav aria-label="{{ $definition['sections'] }}">
                @foreach ($pageSections as $block)<a href="#attivita-{{ $loop->index }}" data-company-tab>{{ $block['title'] }}</a>@endforeach
            </nav>
            <div class="cp-expertise__panels">
                @foreach ($pageSections as $block)
                    <section id="attivita-{{ $loop->index }}" data-company-panel>
                        @if ($template === 'circuito' && $block['image'])<img class="cp-block-image" src="{{ $block['image'] }}" alt="{{ $block['title'] }}" loading="lazy">@endif
                        @include('pages.companies.templates.partials.block-body')
                    </section>
                @endforeach
            </div>
        </div>
        @break
    @case('progetto')
        <div class="cp-dossier">
            @if ($heroImage)<img class="cp-dossier__image" src="{{ $heroImage }}" alt="{{ $company->name }}" loading="lazy">@endif
            <div>@foreach ($pageSections as $block)
                <details class="cp-dossier__entry" @if ($loop->first) open @endif><summary>{{ $block['title'] }}</summary>
                    @if ($block['content'])<div class="ksm-richtext">{{ \App\Support\RichText::render($block['content']) }}</div>@endif
                    @if ($contactTarget)<a class="cp-text-link" href="{{ $contactTarget }}" data-contact-subject="{{ $block['title'] }}">Parliamo del tuo progetto</a>@endif
                </details>
            @endforeach</div>
        </div>
        @break
    @case('scena')
        <div class="cp-programme">@foreach ($pageSections as $block)
            <article>@if ($block['image'])<img src="{{ $block['image'] }}" alt="{{ $block['title'] }}" loading="lazy">@endif
                <div>@include('pages.companies.templates.partials.block-body')</div>
            </article>
        @endforeach</div>
        @break
    @case('materia')
        <div class="cp-workshop">@foreach ($pageSections as $block)
            <article @class(['cp-workshop__feature' => $loop->first])>
                @if ($block['image'])<img class="cp-block-image" src="{{ $block['image'] }}" alt="{{ $block['title'] }}" loading="lazy">@endif
                <div>@include('pages.companies.templates.partials.block-body')</div>
            </article>
        @endforeach</div>
        @break
    @case('dispensa')
        <div class="cp-dispensa">@foreach ($pageSections as $block)
            <article>@if ($block['image'])<img class="cp-block-image" src="{{ $block['image'] }}" alt="{{ $block['title'] }}" loading="lazy">@endif
                <div>@include('pages.companies.templates.partials.block-body')</div>
            </article>
        @endforeach</div>
        @break
    @case('dimora')
        <div class="cp-stay">@foreach ($pageSections as $block)
            <article>@if ($block['image'])<figure><img class="cp-block-image" src="{{ $block['image'] }}" alt="{{ $block['title'] }}" loading="lazy"></figure>@endif
                <div>@include('pages.companies.templates.partials.block-body')</div>
            </article>
        @endforeach</div>
        @break
    @case('botanica')
        <div class="cp-occasions">@foreach ($pageSections as $block)
            <details @if ($loop->first) open @endif><summary>{{ $block['title'] }}</summary>
                @if ($block['image'])<img class="cp-block-image" src="{{ $block['image'] }}" alt="{{ $block['title'] }}" loading="lazy">@endif
                @if ($block['content'])<div class="ksm-richtext">{{ \App\Support\RichText::render($block['content']) }}</div>@endif
                @if ($contactTarget)<a class="cp-text-link" href="{{ $contactTarget }}" data-contact-subject="{{ $block['title'] }}">Immaginiamolo insieme</a>@endif
            </details>
        @endforeach</div>
        @break
    @case('compagni')
        <div class="cp-pet-shelf">@foreach ($pageSections as $block)
            <article>@if ($block['image'])<img src="{{ $block['image'] }}" alt="{{ $block['title'] }}" loading="lazy">@endif
                <div>@include('pages.companies.templates.partials.block-body')</div>
            </article>
        @endforeach</div>
        @break
    @case('atelier')
        <div class="cp-collections">@foreach ($pageSections as $block)
            <article>@if ($block['image'])<img class="cp-block-image" src="{{ $block['image'] }}" alt="{{ $block['title'] }}" loading="lazy">@endif
                <div>@include('pages.companies.templates.partials.block-body')</div>
            </article>
        @endforeach</div>
        @break
    @case('armonia')
        <div class="cp-journey">@foreach ($pageSections as $block)
            <article>@include('pages.companies.templates.partials.block-body')</article>
        @endforeach</div>
        @break
    @case('presenza')
        <div class="cp-services">@foreach ($pageSections as $block)
            <article><header><h3>{{ $block['title'] }}</h3></header><div>
                @if ($block['content'])<div class="ksm-richtext">{{ \App\Support\RichText::render($block['content']) }}</div>@endif
                @if ($contactTarget)<a class="cp-text-link" href="{{ $contactTarget }}" data-contact-subject="{{ $block['title'] }}">Descrivi la tua richiesta</a>@endif
            </div></article>
        @endforeach</div>
        @break
    @case('movimento')
        <div class="cp-sport-board">@foreach ($pageSections as $block)
            <article>@if ($block['image'])<img class="cp-block-image" src="{{ $block['image'] }}" alt="{{ $block['title'] }}" loading="lazy">@endif
                <div>@include('pages.companies.templates.partials.block-body')</div>
            </article>
        @endforeach</div>
        @break
    @case('lookbook')
        <div class="cp-lookbook">@foreach ($pageSections as $block)
            <article>@if ($block['image'])<img class="cp-block-image" src="{{ $block['image'] }}" alt="{{ $block['title'] }}" loading="lazy">@endif
                <div>@include('pages.companies.templates.partials.block-body')</div>
            </article>
        @endforeach</div>
        @break
    @default
        <div class="cp-essence">@foreach ($pageSections as $block)
            <details @if ($loop->first) open @endif><summary>{{ $block['title'] }}</summary>
                @if ($block['content'])<div class="ksm-richtext">{{ \App\Support\RichText::render($block['content']) }}</div>@endif
                @if ($contactTarget)<a class="cp-text-link" href="{{ $contactTarget }}" data-contact-subject="{{ $block['title'] }}">Parliamone</a>@endif
            </details>
        @endforeach</div>
@endswitch
