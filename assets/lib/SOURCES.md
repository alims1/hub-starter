# assets/lib — third-party browser libraries and fonts, hosted here

Every library and font a page loads is served from this folder, never from an internet CDN,
so the hub keeps working on the internal network when the internet is down.

**Adding or upgrading a library:** download the exact file into `assets/lib/<name>/<version>/`,
add a row below with its SHA-256, and load it with `hub_url('assets/lib/...')`.
Never edit a file in place; a new version gets a new folder.

Tailwind is the in-browser build (3.4.17), so a page's inline `tailwind.config` works unchanged.

| File | Downloaded from | SHA-256 |
|---|---|---|
| `tailwindcss/3.4.17/tailwind.js` | https://cdn.tailwindcss.com/3.4.17 | download: `176e894661aa9cdc9a5cba6c720044cbbf7b8bd80d1c9a142a7c24b1b6c50d15`; as shipped: `1b3d93fb24a8298e876db22b857e8d9e65bf102b7ec0c79dc86b2434b1e9be8b` |
| `sortablejs/1.15.6/Sortable.min.js` (MIT; drag reordering on Menu Maintenance) | https://cdn.jsdelivr.net/npm/sortablejs@1.15.6/Sortable.min.js | `6d0a831fc19b4bae851797ad3393157e861afb7862459c11226359b27e2c4337` (unmodified) |

The shipped `tailwind.js` differs from the download in one string: the console warning that
named the Play CDN host now reads "The in-browser Tailwind build should not be used in production."

**PHPMailer** (server-side, in `/PHPMailer/`, not under `assets/lib`): v7.5.0 from
https://github.com/PHPMailer/PHPMailer/archive/refs/tags/v7.5.0.zip (zip SHA-256
`eb50379ac732017544779c4871df76a695e6708bbbebfcd68af6b5c503e3ebab`), LGPL 2.1. Only these files are kept, unmodified:

| File | SHA-256 |
|---|---|
| `src/PHPMailer.php` | `0c2bc61099d9d2716dc39727f0b13172c124911b2cb93b1e3e0e5293ab190aa3` |
| `src/SMTP.php` | `69d1a11019ba0d4d43d3715dedb6818dbefbfb8b52a88933b784e045a6a2d121` |
| `src/Exception.php` | `22ab858ae438d98f58f41f38ad2191d1b0d59570aebea0463a7948cfae1021b7` |
| `src/OAuthTokenProvider.php` | `f2318ea1b2841b2481b636e205c281a733f9de944a71ae403e0b59fa71219572` |
| `LICENSE` | `a1a33180d02960ab1c5de36cf20b1a2f0fe9888d83826ad263da5db52f1b183b` |

`PHPMailer/README.md` is the kit's own note (where the files came from, how to upgrade), not
part of the download.

**Fonts** (`fonts/`): Inter, JetBrains Mono and Saira Semi Condensed, from Google Fonts
(SIL Open Font License 1.1), `latin` + `latin-ext` subsets only (covers Spanish accents).
One stylesheet per family; the `.woff2` files are in `fonts/files/`. The licence text and
each family's copyright notice are in `fonts/LICENSE-OFL.txt` (text from
https://openfontlicense.org/documents/OFL.txt, notices from each family's `OFL.txt` in the
google/fonts repository).
