<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="description" content="Zenvory — the operations cockpit for marketplace sellers. Orders, returns, claims, stock, and real profit in one place." />
    {{-- The three faces the design is built on. Same families, same weights and
         same axes as the Vite/React build's index.html — Bricolage Grotesque for
         display, Instrument Sans for body, Spline Sans Mono for every numeral. --}}
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400..800&family=Instrument+Sans:ital,wght@0,400..700;1,400..700&family=Spline+Sans+Mono:wght@400..600&display=swap" rel="stylesheet" />
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%230E6B63'/%3E%3Cpath d='M8 21l5-9 4 6 3-4 4 7' stroke='%23FAF9F6' stroke-width='2.4' fill='none' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E" />
    <title>Zenvory — Seller Operations</title>

    {{-- Support contact, from config/zenvory.php. A JSON island rather than a
         VITE_ build variable on purpose: the number that answers WhatsApp is
         deployment configuration, and changing it should be an env edit and a
         cache clear — not a rebuild of the whole client. marketing/lib/site.js
         reads this back and falls back to safe empties if it is absent, so the
         SPA still boots if the tag is ever missing. --}}
    <script id="zv-site" type="application/json">@json(config('zenvory.support'))</script>

    @vite(['resources/css/styles.css', 'resources/js/app.js'])
  </head>
  <body>
    <div id="root"></div>
  </body>
</html>
