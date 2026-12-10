# wp-desk: instrukcje dla AI i współautorów

Publiczna wtyczka open source (GPL-2.0-or-later): wspólna skrzynka na zgłoszenia z formularzy WWW (wygląd i obsługa jak mały helpdesk). Autor: Mariusz Jarota. Aktualizacje i wydania jak w pozostałych wtyczkach (CI).

## Kontrakt (nie łam)
- Repozytorium = slug = katalog w ZIP-ie = `wp-desk`. Plik główny `wp-desk.php`: zachowaj `Author: Mariusz Jarota` i linię ` * Version: X.Y.Z`.
- **Nie edytuj wersji ręcznie**: nadaje ją CI z Conventional Commits (`feat:` minor, `feat!:`/`BREAKING CHANGE:` major, reszta patch).
- Nie usuwaj ani nie osłabiaj `.github/workflows/release.yml`. Nie dodawaj własnych updaterów, webhooków, cronów ani manifestów.
- PHP 7.4+, WordPress 6.5+. Bez zależności i bibliotek zewnętrznych.

## Zakres
- **Zgodność z WP-Store** (mariuszjarota/wp-store): instaluje z archiwum tagu `vX.Y.Z` (zipball), nie z assetu wydania. Trzymaj `wp-store.json` (type plugin, slug wp-desk, **bez wersji**, żeby nie rozjeżdżała się z CI) i `.gitattributes` z `export-ignore` dla tests/docs/.github/CLAUDE.md. Nagłówek: Plugin Name, SemVer Version, Text Domain.
- **Samodzielna i niezależna od ekosystemu `de-*`**. Jedyny ślad to opcjonalny adapter de-formularz (`de_form_lead_saved`, CPT `zgloszenia`) w `includes/sources.php`; żadnych `require` ani zależności. Publiczny kod nie zawiera nic specyficznego dla Dobrego Elektryka poza tym adapterem.
- Model: CPT `wpdesk_ticket` (prywatny) + `wpdesk_msg` (dzieci, kierunek `in`/`out`/`note`). Meta `_wd_*`. Prefiks funkcji `wpdesk_`, klasy CSS `wpd-`.
- Adaptery formularzy wołają tylko `wpdesk_ingest()`; wybór źródeł w ustawieniach. Nowy adapter = hook + test z payloadem + wiersz w README.
- Odpowiedź jest zapisywana **przed** wysyłką; awaria poczty nie gubi treści. Nigdy nie wstawiaj danych odwiedzającego do nagłówków maila (`wpdesk_line()`).
- Panel: admin-post z nonce i `wpdesk_cap()`; cały output przez `esc_*`. Interfejs po angielsku (`__()`, domena `wp-desk`); tłumaczenie PL w planach.
- README jest wizytówką publicznego projektu: trzymaj je aktualne (adaptery, hooki, roadmapa) i szczere co do tego, co nie było testowane na żywych wtyczkach.

## Testy
`php tests/run.php` (stuby WordPressa w tests/stubs.php). Zrzuty ekranu w `docs/` są generowane ze stubów przez Playwright.
Zasady treści: nie wymyślaj cen, opinii ani statystyk; dane demo tylko fikcyjne.
