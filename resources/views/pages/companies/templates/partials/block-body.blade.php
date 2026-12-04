<h3>{{ $block['title'] }}</h3>
@if ($block['content'])<div class="ksm-richtext">{{ \App\Support\RichText::render($block['content']) }}</div>@endif
@if ($contactTarget)<a class="cp-text-link" href="{{ $contactTarget }}" data-contact-subject="{{ $block['title'] }}">Richiedi informazioni</a>@endif
