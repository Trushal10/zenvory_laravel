/** @type {import('tailwindcss').Config} */
export default {
  // Same globs the Vite/React build scanned, re-pointed at the Laravel tree:
  // the Blade shell that boots the SPA, plus every Vue SFC and plain JS module.
  content: ['./resources/views/**/*.blade.php', './resources/js/**/*.{js,vue}'],
  darkMode: 'class',
  theme: {
    extend: {
      colors: {
        paper: 'rgb(var(--paper) / <alpha-value>)',
        card: 'rgb(var(--card) / <alpha-value>)',
        ink: 'rgb(var(--ink) / <alpha-value>)',
        // One step up from `ink`: the raised panel on an ink ground — the hero's
        // leak meter, Card's `ink` tone. Both were already asking for
        // `bg-inkSoft`, which Tailwind silently dropped because the token did
        // not exist here, leaving the meter transparent on the hero and Card's
        // ink tone as paper-white text on a paper page. Declared with the same
        // CSS-variable form as its neighbours so it follows the theme.
        inkSoft: 'rgb(var(--ink-soft) / <alpha-value>)',
        sub: 'rgb(var(--sub) / <alpha-value>)',
        line: 'rgb(var(--line) / <alpha-value>)',
        // Product tokens keep their CSS-variable form so they follow the theme.
        // The numeric shades below are fixed hex: the marketing pages are a
        // single, committed light design and must not invert in dark mode.
        teal: {
          DEFAULT: 'rgb(var(--teal) / <alpha-value>)',
          deep: 'rgb(var(--teal-deep) / <alpha-value>)',
          tint: 'rgb(var(--teal-tint) / <alpha-value>)',
          50: '#EDF6F4',
          100: '#E3F0EE',
          200: '#C2DFDA',
          300: '#94C8C0',
          400: '#4FA79C',
          500: '#0E6B63',
          600: '#0B5A53',
          700: '#094F49',
          800: '#073C38',
          900: '#052A27',
        },
        gold: {
          DEFAULT: 'rgb(var(--gold) / <alpha-value>)',
          100: '#FBEFD9',
          300: '#EFC172',
          500: '#D68D22',
          700: '#A96A13',
        },
        loss: {
          DEFAULT: 'rgb(var(--loss) / <alpha-value>)',
          100: '#F7E2E0',
          300: '#DE8C86',
          500: '#BD3E37',
          700: '#8E2B26',
        },
        info: 'rgb(var(--info) / <alpha-value>)',

        /**
         * The de-emphasised tone: input placeholders, "optional" markers, result
         * counts, the "in writing" stamp on a guide card.
         *
         * Was #8A9995, which is 2.8:1 on paper — WCAG AA wants 4.5:1 for text
         * this size, and axe flagged it on /guides and /contact. Every use of it
         * is small type (11–12px), so there is no large-text exemption to lean
         * on either.
         *
         * #626E6A clears 4.5:1 against all four light grounds the marketing site
         * puts it on — paper (5.04), card (5.31), teal-50 (4.82) and gold-100
         * (4.66) — while staying a step lighter than `sub` at #5C6A66, which is
         * the whole reason the token exists. Anything lighter fails one of the
         * two tinted grounds even when it passes on paper.
         */
        mute: '#626E6A',
      },

      // Marketing display scale — unused by the product app.
      fontSize: {
        // `display` is the home hero only — it is deliberately huge.
        display: ['clamp(2.6rem, 6.2vw, 5rem)', { lineHeight: '1.02', letterSpacing: '-0.033em' }],
        // `pageTitle` is the h1 on every OTHER page. Sub-pages were reusing
        // `display`, which put an 80px headline on a contact form and left the
        // right half of the viewport empty.
        pageTitle: ['clamp(2.25rem, 4.8vw, 3.5rem)', { lineHeight: '1.06', letterSpacing: '-0.03em' }],
        h2: ['clamp(1.9rem, 3.6vw, 2.9rem)', { lineHeight: '1.12', letterSpacing: '-0.025em' }],
        // The step the scale was missing. Between `h2` at up to 46px and `h3` at
        // 19px there was nothing, so a heading that leads a COLUMN rather than a
        // section had to pick one: the contact form's two column headings took
        // `h2` and came out nearly as large as the page's own h1, while the
        // guides featured card and its signup block each hand-rolled the same
        // clamp() inline. This is that clamp, named — no visual change to the
        // two that already used it, and the fix for the two that could not.
        h2Sub: ['clamp(1.5rem, 2.4vw, 2rem)', { lineHeight: '1.2', letterSpacing: '-0.02em' }],
        h3: ['1.175rem', { lineHeight: '1.35', letterSpacing: '-0.012em' }],
        lede: ['clamp(1.05rem, 1.5vw, 1.2rem)', { lineHeight: '1.62' }],
      },
      transitionTimingFunction: { spring: 'cubic-bezier(.22,1,.36,1)' },
      fontFamily: {
        display: ['"Bricolage Grotesque"', 'system-ui', 'sans-serif'],
        sans: ['"Instrument Sans"', 'system-ui', 'sans-serif'],
        mono: ['"Spline Sans Mono"', 'ui-monospace', 'monospace'],
      },
      boxShadow: {
        lift: '0 1px 2px rgb(22 33 31 / 0.04), 0 8px 24px -12px rgb(22 33 31 / 0.18)',
        pop: '0 2px 6px rgb(22 33 31 / 0.06), 0 20px 48px -16px rgb(22 33 31 / 0.28)',
        hair: '0 1px 2px rgb(15 25 23 / 0.05)',
        ring: '0 0 0 1px rgb(15 25 23 / 0.08)',
      },
      borderRadius: { xl2: '1.125rem', xl3: '1.75rem' },
    },
  },
  plugins: [],
};
