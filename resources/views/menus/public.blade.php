{{--
    Public menu reached by the QR code (issue #17).
    Self-contained on purpose: no script, no cookie, nothing loaded from another
    site, so a diner's phone shows it fast and the page sets nothing on it.
    Every value goes through {{ }}, which escapes HTML.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- The link is only for people who scan the QR code. --}}
    <meta name="robots" content="noindex">
    <title>{{ $menu->name }} · Menu et allergènes</title>
    <style>
        :root { color-scheme: light dark; --ink: #192c25; --paper: #f8f7f1; --muted: #4a584f; --line: #d9dfd5; --accent: #184b39; }
        @media (prefers-color-scheme: dark) { :root { --ink: #eef2ea; --paper: #13201b; --muted: #c3cfc6; --line: #34473e; --accent: #d9ef9d; } }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--paper); color: var(--ink); font: 16px/1.5 system-ui, -apple-system, sans-serif; }
        main { max-width: 640px; margin: 0 auto; padding: 24px 16px 48px; }
        h1 { margin: 0 0 4px; font-family: Georgia, serif; font-weight: 400; font-size: 2rem; line-height: 1.15; }
        h2 { margin: 32px 0 8px; font-size: 1.2rem; border-bottom: 1px solid var(--line); padding-bottom: 4px; }
        .muted { color: var(--muted); font-size: 0.9rem; }
        ul.dishes { list-style: none; margin: 0; padding: 0; }
        ul.dishes li { padding: 10px 0; border-bottom: 1px solid var(--line); }
        .dish { font-weight: 600; }
        details { margin-top: 20px; border: 1px solid var(--line); border-radius: 10px; padding: 10px 14px; }
        summary { cursor: pointer; font-weight: 600; }
        fieldset { border: 0; margin: 8px 0 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 6px; }
        label { display: flex; gap: 8px; align-items: center; min-height: 32px; }
        input[type=checkbox] { width: 20px; height: 20px; }
        .actions { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; margin-top: 12px; }
        button { font: inherit; padding: 8px 16px; border-radius: 8px; border: 0; background: var(--accent); color: var(--paper); }
        a { color: var(--accent); text-underline-offset: 3px; }
        :focus-visible { outline: 3px solid #a45617; outline-offset: 2px; }
        footer { margin-top: 40px; }
    </style>
</head>
<body>
<main>
    <h1>{{ $menu->name }}</h1>
    @if ($menu->week_start)
        <p class="muted">Semaine du {{ $menu->week_start->translatedFormat('j F Y') }}</p>
    @endif
    <p class="muted">Les allergènes de chaque plat ont été vérifiés par le restaurant. En cas de doute, demandez au personnel.</p>

    <details @if ($excluded) open @endif>
        <summary>Filtrer par allergène</summary>
        <form method="get" action="{{ route('menus.public', $menu->qr_token) }}">
            <fieldset>
                <legend class="muted">Masquer les plats qui contiennent :</legend>
                @foreach ($allergens as $allergen)
                    <label>
                        <input type="checkbox" name="sans[]" value="{{ $allergen->value }}" @checked(in_array($allergen, $excluded, true))>
                        {{ $allergen->label() }}
                    </label>
                @endforeach
            </fieldset>
            <div class="actions">
                <button type="submit">Filtrer</button>
                @if ($excluded)
                    <a href="{{ route('menus.public', $menu->qr_token) }}">Tout afficher</a>
                @endif
            </div>
        </form>
    </details>

    @if ($excluded)
        <p class="muted" role="status">
            Plats sans : {{ collect($excluded)->map(fn ($allergen) => mb_strtolower($allergen->label()))->join(', ', ' ni ') }}.
        </p>
    @endif

    @forelse ($sections as $section)
        <section>
            <h2>{{ $section['name'] }}</h2>
            @if ($section['dishes'])
                <ul class="dishes">
                    @foreach ($section['dishes'] as $dish)
                        <li>
                            <span class="dish">{{ $dish['name'] }}</span><br>
                            <span class="muted">
                                @if ($dish['allergens'])
                                    Allergènes : {{ collect($dish['allergens'])->map(fn ($allergen) => $allergen->label())->join(', ') }}
                                @else
                                    Aucun des 14 allergènes réglementaires
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="muted">{{ $excluded ? 'Aucun plat de cette section ne convient à ce filtre.' : 'Aucun plat pour l\'instant.' }}</p>
            @endif
        </section>
    @empty
        <p>Ce menu est encore vide.</p>
    @endforelse

    <footer class="muted">
        Menu publié avec recettIA. Cette page ne dépose aucun cookie.
        <a href="{{ route('legal') }}#confidentialite">Mentions légales et confidentialité</a>
    </footer>
</main>
</body>
</html>
