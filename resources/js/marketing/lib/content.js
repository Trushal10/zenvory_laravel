/**
 * Zenvory — the whole site's words and numbers.
 *
 * Every string on the marketing site comes from this file. Nothing is written
 * inline in a component. If a figure changes, it changes here once.
 *
 * ── RENDERING CONTRACTS (read before consuming this file) ────────────────────
 *
 * 1. NUMERALS. Every numeral rendered anywhere — rupees, percentages, counts,
 *    prices, dates, step indices — goes in `font-mono tabular-nums`. Where a
 *    figure sits inside a prose string (hero title, problem closing line,
 *    testimonial quotes), the consuming component must split it out and wrap
 *    it. A regex that works for all of these:
 *
 *      const MONEY = /(₹[\d,]+(?:\.\d+)?|\b\d[\d,]*(?:\.\d+)?%?)/g;
 *      text.split(MONEY).map((part, i) =>
 *        MONEY.test(part)
 *          ? <span key={i} className="font-mono tabular-nums">{part}</span>
 *          : part)
 *
 * 2. MONEY. Numeric fields (leak rows, plan prices) are raw NUMBERS. Format
 *    them through `inr()` from src/lib/money.js — never hand-write a string.
 *    Pre-formatted rupee strings appear only inside prose and inside the
 *    pricing comparison table, where cells are mixed text.
 *
 * 3. EYEBROWS. Stored as plain sentence text. The `···· ` prefix from the copy
 *    deck is a design device — the <Eyebrow> component draws it, not this file.
 *
 * 4. LINKS. Every `to` is a real route (/ /pricing /about /guides /contact) or
 *    a route-plus-anchor into the home page (/#how /#features /#screens /#faq).
 *    Router note: ScrollToTop must skip its scroll-to-top when the location has
 *    a hash, otherwise the /#how links land at the top of the page instead.
 *
 * 5. Auth is live in the app: "Start free" routes to /register and the nav
 *    login link to /login. Genuine "talk to us" actions still go to /contact.
 *
 * 6. CONTACT DETAILS ARE NOT WORDS. The WhatsApp number and support address are
 *    deployment configuration, not copy: they arrive from config/zenvory.php
 *    through lib/site.js. This file imports them so a channel's prose can name
 *    the address, but it never declares one. An unset WhatsApp number is a real
 *    state — `hasWhatsApp` is false and every WhatsApp route is hidden — which
 *    is why the placeholder that used to sit here, with a comment asking
 *    somebody to remember to change it, is gone.
 */

import { SITE, emailHref, hasWhatsApp, whatsappHref } from './site';

const SUPPORT_EMAIL = SITE.email;

export const CONTENT = {
  /* ───────────────────────────────────────────────────────────── brand ── */
  brand: {
    name: 'Zenvory',
    tagline:
      'Post-sale operations for Indian marketplace sellers — reconciliation, returns, claims, stock and job work, in one place.',
  },

  /* ─────────────────────────────────────────────────────────────── nav ── */
  nav: {
    links: [
      { label: 'How it works', to: '/#how' },
      { label: 'Features', to: '/#features' },
      { label: 'Pricing', to: '/pricing' },
      { label: 'Tools', to: '/tools/shipping-label-cropper' },
      { label: 'Guides', to: '/guides' },
      { label: 'About', to: '/about' },
    ],
    login: { label: 'Log in', to: '/login' },
    cta: { label: 'Start free', to: '/register' },
  },

  /* ────────────────────────────────────────────────────────────── hero ── */
  hero: {
    eyebrow: 'Post-sale operations for marketplace sellers',
    title: 'You sold ₹1,04,500. You kept ₹37,350.',
    titleAccent: 'Zenvory shows you where the rest went.',
    lede:
      'The sale is not the finish line — fees, returns, RTO and claim windows all move after the order is marked delivered, and none of that shows up in a WhatsApp forward. Zenvory reads the payment and order reports you already download, matches every sub-order to what actually landed in your bank, and tells you exactly what is still owed to you.',
    primary: { label: 'Start free', to: '/register' },
    secondary: { label: 'See how it works', to: '/#how' },
    reassurance:
      'No card needed. Works with the report files you already download — no API access, no marketplace login, no code.',
    meter: {
      eyebrow: 'One month, one seller',
      caption:
        'Every line here comes from a report file, not from typing. The ₹3,400 recovered is money the seller would have written off.',
      note: 'Figures shown are a sample month from a demo account.',
    },
  },

  /* ──────────────────────────────────────────────── leak meter figures ── */
  // Signed numbers. They add up to the net: 104500 − 18600 − 49200 − 2750 + 3400 = 37350.
  leak: {
    rows: [
      { label: 'Gross sales', value: 104500, kind: 'gross' },
      { label: 'Marketplace fees', value: -18600, kind: 'out' },
      { label: 'Product cost', value: -49200, kind: 'out' },
      { label: 'Packaging', value: -2750, kind: 'out' },
      { label: 'Claims recovered', value: 3400, kind: 'in' },
    ],
    net: { label: 'Net profit', value: 37350 },
  },

  /* ─────────────────────────────────────────────────────────── problem ── */
  problem: {
    eyebrow: 'Where the money goes quiet',
    title: 'Nobody steals it. It just never comes back.',
    lede:
      'Three leaks account for most of what a small seller loses every month, and all three are invisible in a paper register.',
    cards: [
      {
        figure: 41200,
        unit: '₹', // currency unit, rendered before the figure
        label: 'sitting unsettled across 96 sub-orders',
        body:
          'You count it as sales the day it ships, so you never notice the ones that stop short of your bank — the oldest in this pile is 34 days old.',
        tone: 'loss',
      },
      {
        figure: 11300,
        unit: '₹',
        label: '19 return units marked returned, never received',
        body:
          'The report says the piece came back to you. Your godown shelf says otherwise, and the stock count quietly goes wrong from that day forward.',
        tone: 'loss',
      },
      {
        figure: 9250,
        unit: '₹',
        label: '11 claims closed unfiled last quarter',
        body:
          'Every claim has a window. Miss it by one day and a wrong deduction becomes a permanent one — nobody sends a reminder.',
        tone: 'gold',
      },
    ],
    closing:
      'That is roughly ₹61,750 a month a seller can see only after somebody sits down and matches every sub-order ID by hand. Zenvory does the matching.',
  },

  /* ─────────────────────────────────────────────────────── how it works ── */
  how: {
    eyebrow: 'How it works',
    title: 'Three steps. The first one takes four minutes.',
    lede:
      'You already download the payment report and the order report. Zenvory starts there — nothing new to install on your desk, nothing to ask the marketplace for.',
    steps: [
      {
        index: '01',
        title: 'Import the reports you already have',
        body:
          'Drop in the CSV or Excel files you download each week — payment report, order report, returns report. Zenvory reads the columns, keeps every row, and never asks you to retype a single sub-order ID.',
        detail:
          'Auto-mapping reads your column headers and matches them to sub-order ID, order date, sale price, fee heads, return status and settlement date. When a header is unfamiliar it asks you once, then remembers that format for every future upload.',
      },
      {
        index: '02',
        title: 'Match every sub-order to what actually landed',
        body:
          'Each sub-order is joined to its payment line, its return record and its RTO status, so a delivered order and a paid order stop being the same thing. Where the payout has not landed yet, profit is calculated on expected rates and flagged as an estimate.',
        detail:
          'Per-order P&L subtracts the actual fee heads from the payment report, your COGS, and packaging cost — giving you profit on one piece, not an average across the catalogue. Anything estimated carries an "est" tag until the real settlement arrives and overwrites it.',
      },
      {
        index: '03',
        title: 'Chase what is owed, before the window shuts',
        body:
          'Short payments, missing returns and wrong deductions land in a claims pipeline that moves draft → filed → approved → paid. Each claim carries the sub-order ID, the amount, the evidence you attached and the date its window closes.',
        detail:
          'Zenvory raises an alert the day a claim window enters its last 72 hours, and every alert opens the exact filtered list behind it — not a general dashboard you then have to search.',
      },
    ],
  },

  /* ────────────────────────────────────────────────────────── features ── */
  // icon values are lucide-react export names, verified against v0.441.0
  features: {
    eyebrow: 'What is inside',
    title: 'Six things that decide whether a month made money.',
    lede:
      'Every one of them is on every plan, including the free one. Nothing here is an add-on and nothing is charged per order.',
    items: [
      {
        icon: 'ReceiptIndianRupee',
        title: 'Honest per-order P&L',
        body:
          'Profit is calculated on each sub-order: sale price, the actual fee heads from your payment report, COGS, and packaging. When the payout has not settled yet the figure is marked "est" and shown in grey, so you always know which rupees are real and which are still expected.',
      },
      {
        icon: 'Undo2',
        title: 'Returns and RTO tracking',
        body:
          'Every return and RTO is tracked from the day it is marked to the day the piece is physically back on your shelf. Units that stay open past your set number of days are listed separately, so you can see the ₹11,300 of stock that exists only on paper.',
      },
      {
        icon: 'ShieldCheck',
        title: 'Claims pipeline',
        body:
          'Short payments, missing returns and wrong deductions become claims that move through draft → filed → approved → paid, with the sub-order ID and amount attached to each one. Every claim shows its closing date, so a window never expires because it was sitting in somebody’s head.',
      },
      {
        icon: 'Boxes',
        title: 'Stock as a movement ledger',
        body:
          'Stock is never a number somebody types. It is the sum of movements — goods received, sold, returned to shelf, damaged, transferred between godowns — so you can open any figure and read the line that changed it, with the date and the person’s name.',
      },
      {
        icon: 'Scissors',
        title: 'Job-work tracking',
        body:
          'Track pieces sent out for stitching, dyeing, printing and embroidery, and what came back from each vendor. Zenvory holds issued quantity against received quantity per lot, so a 340-out, 312-back lot shows up as a shortage instead of quietly becoming your loss.',
      },
      {
        icon: 'BellRing',
        title: 'Alerts that go somewhere',
        body:
          'Alerts fire on payouts overdue past your settlement cycle, claim windows closing, returns not received, negative-margin SKUs and stock about to run out. Tap one and it opens the exact filtered screen — the 96 unsettled sub-orders, already sorted oldest first.',
      },
    ],
  },

  /* ────────────────────────────────────────────────────────── benefits ── */
  // value is a number for the SETTLE count-up; suffix is rendered after it.
  benefits: {
    eyebrow: 'What changes',
    title: 'What is different by the end of the first month.',
    lede:
      'Not a new way of working. The same reports, the same claims, the same shelf — matched, dated and owned by somebody.',
    items: [
      {
        value: 4,
        suffix: ' min',
        label: 'From download to reconciled',
        body:
          'Drop in last month’s payment, order and returns files and the matching is finished before your tea goes cold. No data entry, no cleaning the file first, no sub-order ID typed by hand.',
      },
      {
        value: 72,
        suffix: ' hrs',
        label: 'Notice before a claim window shuts',
        body:
          'Every claim carries the date its window closes. The alert fires with three days left and opens the exact filtered list, sub-order IDs and amounts already attached.',
      },
      {
        value: 100,
        suffix: '%',
        label: 'Of what you recover stays yours',
        body:
          'A flat monthly fee and nothing on top. If Zenvory surfaces ₹27,800 of short payments you had written off, you keep ₹27,800 — we never touch your bank account or your marketplace account.',
      },
      {
        value: 5,
        suffix: '',
        label: 'Roles, so the floor never sees your margins',
        body:
          'Owner, manager, packer, accountant and a read-only auditor for your CA. A packer updates returns without seeing profit; an auditor checks every figure without changing one.',
      },
    ],
  },

  /* ─────────────────────────────────────────────────────────── useCases ── */
  useCases: {
    eyebrow: 'Who it is for',
    title: 'Three shops we had on the desk while building this.',
    lede: 'Different sizes, same month-end problem: money that left and never came back.',
    items: [
      {
        persona: 'Two people, 400 sarees a month',
        meta: 'Surat · 2 seats',
        body:
          'One person packs and ships, the other handles the courier returns and calls the marketplace when a deduction looks wrong. There is no accountant on the payroll, so the payment report gets opened once a month and mostly gets believed.',
        outcome:
          'Per-order P&L on 400 pieces, and an alert 72 hours before each claim window shuts — because the claims they lose are the ones they simply forget, not the ones they lose an argument about.',
      },
      {
        persona: 'Ten people, one kurti brand',
        meta: 'Jaipur · 5 to 15 seats',
        body:
          'A packer, a returns clerk, an accountant, a photographer, a small office and roughly 600 live designs across 5 sizes each. Their register and their shelf stop agreeing by the second week of every month, and nobody can say which is wrong.',
        outcome:
          'Returns and RTO tracked from the day they are marked to the day the piece is back on the shelf, and a stock figure they can open and read line by line instead of arguing about.',
      },
      {
        persona: 'Kids-wear, five job-work vendors',
        meta: 'Tiruppur · 15 seats',
        body:
          'Cutting happens in-house, stitching and printing go out to five vendors, and the pieces come back in lots over three weeks. A lot that goes out at 340 and comes back at 312 is a real ₹ figure, but on paper it is a phone call somebody meant to make.',
        outcome:
          'Issued quantity held against received quantity per lot per vendor, and a per-piece cost that includes job work instead of pretending it is fabric plus a guess.',
      },
    ],
  },

  /* ─────────────────────────────────────────────────────────── screens ── */
  screens: {
    eyebrow: 'Inside the app',
    title: 'Plain screens. Numbers you can argue with.',
    lede:
      'Nothing to configure before it is useful. Every screen opens on the figure you came for, and every figure opens on the rows behind it.',
    items: [
      {
        title: 'Dashboard',
        caption:
          'The month in six figures — gross sales, fees, COGS, claims recovered, net profit, and how much is still unsettled.',
        url: 'zenvory.in/app/dashboard',
      },
      {
        title: 'Order drawer',
        caption:
          'One sub-order opened end to end: fee breakup, return status, claim state, settlement date, and the exact profit on that single piece.',
        url: 'zenvory.in/app/orders/SO-48213',
      },
      {
        title: 'P&L by SKU',
        caption:
          'Every design ranked by net profit per piece, so the loss-makers sit at the bottom where you cannot miss them.',
        url: 'zenvory.in/app/pnl/sku',
      },
    ],
  },

  /* ────────────────────────────────────────────────────── testimonials ── */
  testimonials: {
    eyebrow: 'From sellers',
    title: 'What changed in the first two months.',
    disclosure:
      'Illustrative accounts based on typical seller workflows. Names and businesses are fictional.',
    items: [
      {
        quote:
          'I was filing claims only when I remembered. In two months Zenvory found ₹27,800 of short payments I had already written off. Most of it was small — ₹180 here, ₹340 there — but it was sitting in 60-70 sub-orders that nobody had time to match.',
        name: 'Nilesh Ramani',
        role: 'Owner, Shree Ambika Sarees',
        city: 'Surat',
        initials: 'NR',
        outcome: '₹27,800 recovered in two months',
      },
      {
        quote:
          'Our returns register and our shelf never agreed. Now I can see which units were marked returned and never reached us — last month that was ₹18,400 of stock. I still argue with the numbers, but at least the numbers have a sub-order ID behind them.',
        name: 'Pooja Agarwal',
        role: 'Founder, Rangrez Kurti Co.',
        city: 'Jaipur',
        initials: 'PA',
        outcome: '₹18,400 of paper stock found',
      },
      {
        quote:
          'The per-piece P&L was uncomfortable to read. Four of our fast-moving designs were losing ₹22 a piece after fees and RTO — about ₹9,600 a month. We reworked the pricing on those and stopped two. Nothing clever, we just could not see it before.',
        name: 'M. Saravanan',
        role: 'Partner, Little Loom Kids',
        city: 'Tiruppur',
        initials: 'MS',
        outcome: '₹9,600 a month of loss-makers stopped',
      },
    ],
  },

  /* ─────────────────────────────────────────────────────────── pricing ── */
  // plan.price is a NUMBER (format with inr). plan.cta is a label string —
  // link every plan CTA to /contact.
  pricing: {
    eyebrow: 'Pricing',
    title: 'One flat monthly fee. Whatever Zenvory finds, you keep every rupee of it.',
    lede:
      'Every module is on every plan, including the free one — plans differ only in how many SKUs you carry and how many people log in.',
    note:
      'Monthly billing. Cancel anytime. Prices are exclusive of GST, and a GST invoice is issued for every payment. There is no setup fee, no per-order charge and no charge on recovered money.',

    /* Three strings the components used to declare for themselves, each with a
       comment saying it had been "reported upstream". This is upstream. */
    popularBadge: 'Most popular',
    // Free carries an empty `period`, and "₹0" with nothing after it reads as a
    // trial about to end. This is what goes in its place.
    freePeriod: 'forever',
    // The heading over the plan questions on /pricing. The home page's FAQ has
    // its own title; this one is about picking a plan, not about the product.
    faqHead: {
      title: 'What sellers ask before they pick a plan.',
      lede: 'Limits, switching, and what happens on the day you cross one.',
    },

    plans: [
      {
        id: 'free',
        name: 'Free',
        price: 0,
        period: '',
        tagline:
          'The seller who wants to run one month’s reports through it before trusting anything.',
        features: [
          '30 SKUs, 2 seats',
          'Every module — per-order P&L, returns and RTO, claims, stock ledger, job work',
          '8 report imports a month — payment, order and returns files',
          '3 months of order and payment history',
          'In-app alerts for closing claim windows and overdue payouts',
          'Email support, reply within 2 working days',
        ],
        cta: 'Start free',
        popular: false,
      },
      {
        id: 'growth',
        name: 'Growth',
        price: 499,
        period: '/mo',
        tagline: 'A running shop with a packer, an accountant and a few hundred live designs.',
        features: [
          '500 SKUs, 5 seats',
          'Every module, no add-ons and no per-order charges',
          '60 report imports a month, up to 3 godowns',
          '24 months of history, Excel export from any screen',
          'Packer and accountant roles, so the floor never sees your margins',
          'WhatsApp and email support, reply within 1 working day',
        ],
        cta: 'Start Growth',
        popular: true,
      },
      {
        id: 'scale',
        name: 'Scale',
        price: 999,
        period: '/mo',
        tagline:
          'Sellers running more than one godown and sending work out to stitching or dyeing vendors.',
        features: [
          '5,000 SKUs, 15 seats',
          'Unlimited godowns, job-work vendors and report imports',
          'Vendor-wise shortage reports on every job-work lot — issued against received',
          '5 years of history with scheduled weekly Excel exports',
          'WhatsApp alerts when a claim window enters its last 72 hours',
          'A named support contact who knows your report formats',
        ],
        cta: 'Start Scale',
        popular: false,
      },
      {
        id: 'enterprise',
        name: 'Enterprise',
        price: 2499,
        period: '/mo',
        tagline: 'Brands and aggregators with a full ops team and a CA who wants to check the working.',
        features: [
          '1,00,000 SKUs, 100 seats',
          'All 5 roles, including read-only auditor seats for your CA',
          'Full activity log retained for 7 years — every edit, with a name and a timestamp',
          'Scheduled exports plus a month-end reconciliation summary per godown',
          'Onboarding call and migration from your existing registers',
          'Named contact, reply within 4 working hours on WhatsApp',
        ],
        cta: 'Talk to us',
        popular: false,
      },
    ],
    // values order: [Free, Growth, Scale, Enterprise].
    // 'included' renders as a tick; every other cell renders as text.
    comparison: {
      rows: [
        { label: 'SKUs', values: ['30', '500', '5,000', '1,00,000'] },
        { label: 'Team seats', values: ['2', '5', '15', '100'] },
        { label: 'Report imports', values: ['8 a month', '60 a month', 'Unlimited', 'Unlimited'] },
        { label: 'Order reconciliation', values: ['included', 'included', 'included', 'included'] },
        { label: 'Returns & RTO', values: ['included', 'included', 'included', 'included'] },
        { label: 'Claims pipeline', values: ['included', 'included', 'included', 'included'] },
        {
          label: 'Stock ledger',
          values: [
            'included · 1 godown',
            'included · 3 godowns',
            'included · unlimited godowns',
            'included · unlimited godowns',
          ],
        },
        {
          label: 'Job work',
          values: [
            'included · 2 vendors',
            'included · 10 vendors',
            'included · unlimited vendors',
            'included · unlimited vendors',
          ],
        },
        {
          label: 'Alerts',
          values: ['In-app', 'In-app + email', 'In-app + email + WhatsApp', 'In-app + email + WhatsApp'],
        },
        {
          label: 'Exports',
          values: [
            'Account data export',
            'Excel, from any screen',
            'Excel + scheduled weekly',
            'Excel + scheduled + activity log',
          ],
        },
        {
          label: 'Roles',
          values: [
            '2 — owner, manager',
            '4 — adds packer, accountant',
            '4 — adds packer, accountant',
            '5 — adds read-only auditor',
          ],
        },
        {
          label: 'Support channel',
          values: [
            'Email · 2 working days',
            'WhatsApp + email · 1 working day',
            'Named contact · WhatsApp + email',
            'Named contact · 4 working hours',
          ],
        },
      ],
    },
    faqs: [
      {
        q: 'What counts as one SKU?',
        a: 'One line in your stock ledger. A design in one colour and one size is one SKU, so a kurti running in 5 sizes counts as 5 and a saree design that ships in a single size counts as 1. Bundles count as the SKU you actually hold on the shelf, not as each piece inside them. Archive a design you have stopped running and it stops counting from that day, while its old orders, returns and claims stay readable in your history.',
      },
      {
        q: 'What happens if I cross my SKU limit?',
        a: 'Nothing breaks and nothing gets deleted. Your imports keep running, your claims keep moving and every figure on screen stays correct — you get a banner on the dashboard and 14 days to either archive what you are no longer selling or move up a plan. If you do neither, adding new SKUs pauses until you are back under the limit; reconciliation of what you already have never stops. We are not going to hold a month of your payment data hostage over 40 extra designs.',
      },
      {
        q: 'Can I change plan in the middle of a month?',
        a: 'Yes, both ways, and there is no fee to switch. An upgrade takes effect the moment you confirm it, and you pay only the difference for the days left in the cycle. A downgrade takes effect at the end of the month you have already paid for, so nobody loses a seat mid-cycle — you keep everything until the date on the invoice, then the lower limits apply.',
      },
      {
        q: 'Do you take a cut of what I recover?',
        a: 'No. Zenvory charges a flat monthly fee and nothing else. If it surfaces ₹27,800 of short payments you had written off, you keep ₹27,800 — we never see it, because we never touch your bank account or your marketplace account. Zenvory prepares each claim with the sub-order ID, the amount and the evidence attached, and you file it in the marketplace’s own panel, exactly as you do today.',
      },
      {
        q: 'Is there a contract or a lock-in?',
        a: 'No contract, no minimum term, no annual commitment. Cancel from your settings page — no call, no email chain, no retention offer. Your account stays on the paid plan until the end of the month you have paid for, then drops to Free with your data intact, and you can export everything to Excel before or after that. If you come back in six months, your history is still there.',
      },
    ],
  },

  /* ─────────────────────────────────────────────────────────────── faq ── */
  faq: {
    eyebrow: 'Questions',
    title: 'The five things sellers ask first.',
    lede: hasWhatsApp
      ? 'If yours is not here, send it on WhatsApp — a person answers the same working day.'
      : 'If yours is not here, send it from the contact page — a person answers within one working day.',
    items: [
      {
        q: 'Do I need marketplace API access?',
        a: 'No. Zenvory works entirely from the report files you download yourself — payment report, order report, returns report. There is nothing to apply for, no approval to wait on and no credentials to hand over. You can be reconciling your first month today.',
      },
      {
        q: 'Will my Excel reports work?',
        a: 'Yes — CSV and XLSX both, and the file does not need to be cleaned first. Auto-mapping reads your column headers and matches them to sub-order ID, sale price, fee heads, return status and settlement date; anything it cannot recognise, it asks you about once and then remembers. If a report format changes, your existing mapping keeps working and only the new columns come up for review.',
      },
      {
        q: 'What if a payout hasn’t landed yet?',
        a: 'Profit is still calculated, using the expected fee rates for that order, and the figure is flagged "est" wherever it appears. The moment the settlement shows up in your next payment report, the estimate is replaced with the actual amount and the difference is logged. If the actual is lower than expected, Zenvory raises it as a candidate claim with the sub-order ID attached.',
      },
      {
        q: 'Is my data safe?',
        a: 'Your reports are encrypted in transit and at rest, and stored on servers in India. Only the seats you invite can see your data, every action is written to an activity log with a name and timestamp, and you can export everything to Excel or delete your account and its data at any time. Zenvory has no access to your marketplace account, because it never asks for one.',
      },
      {
        q: 'Can my staff use it?',
        a: 'Yes — there are 5 roles: owner, manager, packer, accountant and a read-only auditor for your CA. Each role sees only what it needs, so a packer can update returns without seeing your margins, and an auditor can check every figure without changing one. The screens are in plain language with sub-order IDs, not accounting jargon, and most staff are working on it the same day.',
      },
    ],
  },

  /* ─────────────────────────────────────────────────────────────── cta ── */
  cta: {
    eyebrow: 'Run one month through it',
    title: 'Your last payment report is already in your Downloads folder. Run it through once.',
    lede:
      'Four minutes to import, and you will know what this month actually paid you — and how much of it is still sitting somewhere else. No card needed, and 30 SKUs with 2 seats stay free for good.',
    primary: { label: 'Start free', to: '/register' },
    secondary: { label: 'See pricing', to: '/pricing' },
  },

  /* ────────────────────────────────────────────────────────── mobileCta ── */
  /* The bar that docks to the bottom of a phone once the hero has scrolled
     past. On desktop the nav's "Start free" is on screen the whole way down;
     on a phone it lives behind a menu button, which on a page this long means
     the primary action is out of reach for most of the scroll. */
  mobileCta: {
    label: 'Free for 30 SKUs. No card.',
    primary: { label: 'Start free', to: '/register' },
    secondary: { label: 'Pricing', to: '/pricing' },
  },

  /* ──────────────────────────────────────────────────────────── notFound ── */
  notFound: {
    code: '404',
    title: 'That page is not on the shelf.',
    lede: 'The link may be old, or the address may have a typo. Nothing is lost — here is everything that is actually here.',
    primary: { label: 'Back to home', to: '/' },
    // The four places a mistyped marketing URL is most likely to have been
    // aiming for. A 404 that only offers "go home" makes the visitor start over.
    links: [
      { label: 'How it works', to: '/#how', hint: 'Three steps, from report file to reconciled month' },
      { label: 'Pricing', to: '/pricing', hint: 'Four plans, every module on all of them' },
      { label: 'Guides', to: '/guides', hint: 'Payment reports, claim windows, true per-piece cost' },
      { label: 'Contact', to: '/contact', hint: 'A person replies within one working day' },
    ],
  },

  /* ──────────────────────────────────────────────────────────── footer ── */
  footer: {
    blurb:
      'Post-sale operations for Indian marketplace sellers — reconciliation, returns, claims, stock and job work, in one place.',
    disclosure:
      'Zenvory is an independent tool. It is not affiliated with, endorsed by, or partnered with any marketplace. Report files are supplied by you, the seller.',
    columns: [
      {
        title: 'Product',
        links: [
          { label: 'How it works', to: '/#how' },
          { label: 'Features', to: '/#features' },
          { label: 'Inside the app', to: '/#screens' },
          { label: 'Pricing', to: '/pricing' },
          { label: 'Label cropper — free', to: '/tools/shipping-label-cropper' },
        ],
      },
      {
        // These used to be four different labels pointing at the same bare
        // /guides — a column of links that all did the same thing. They carry
        // the topic filter now, so each one lands on what its label promises.
        title: 'Learn',
        links: [
          { label: 'All guides', to: '/guides' },
          { label: 'Payment reports', to: '/guides?topic=Payments' },
          { label: 'Claim windows', to: '/guides?topic=Claims' },
          { label: 'Returns and RTO', to: '/guides?topic=Returns' },
          { label: 'Costing your SKUs', to: '/guides?topic=GST' },
        ],
      },
      {
        // "Who it is for" pointed at /about, which is where "About Zenvory"
        // already went. Replaced with the two destinations this column was
        // missing — the questions block and the way back into an account.
        title: 'Company',
        links: [
          { label: 'About Zenvory', to: '/about' },
          { label: 'Questions', to: '/#faq' },
          { label: 'Contact us', to: '/contact' },
          { label: 'Log in', to: '/login' },
        ],
      },
    ],
    // Filtered at render: an unconfigured WhatsApp line drops out rather than
    // rendering a dead href. See lib/site.js.
    contacts: [
      hasWhatsApp ? { kind: 'whatsapp', label: 'WhatsApp support', href: whatsappHref } : null,
      { kind: 'email', label: SUPPORT_EMAIL, href: emailHref },
    ].filter(Boolean),
    legal: `© ${new Date().getFullYear()} Zenvory`,
    madeFor: 'Built in India for sellers in Surat, Jaipur and Tiruppur.',
  },

  /* ───────────────────────────────────────────────────────────── about ── */
  about: {
    eyebrow: 'About Zenvory',
    title: 'The sale is the easy part. We built Zenvory for everything that happens after it.',
    lede:
      'Post-sale operations for Indian marketplace sellers — reconciliation, returns, claims, stock and job work, in one place.',

    /* The page's own section headings. About.vue used to declare these inline
       with a note saying content.js "carries the prose but no section headings —
       the headings below are structural and are reported upstream". They are
       here now, so the page has no words of its own. */
    sections: {
      why: {
        eyebrow: 'Why it exists',
        title: 'A matching sheet, not a discipline problem.',
      },
      who: {
        title: 'Three shops we kept on the desk.',
        lede: 'Every screen was argued against one of these, and dropped when it did not help any of them.',
      },
      notFor: { title: 'What Zenvory is not' },
      principles: {
        eyebrow: 'How we work',
        title: 'Four things that do not move.',
        lede: 'Not a values page. Four decisions already built into the product, each one checkable on a screen.',
      },
      where: {
        eyebrow: 'Where it comes from',
        title: 'Built against three clusters, in their own hours.',
      },
    },

    why: [
      'Nobody in a textile cluster lacks discipline. They lack a matching sheet. Go into a two-person saree shop in Surat on a Tuesday. Orders are written in a register in blue pen. Returns are a stack of grey couriered bags near the door. The accountant gets a WhatsApp forward of a screenshot, once a week, sometimes twice. Everyone knows what shipped. Nobody can tell you what one piece actually paid after fees, because the payout arrives 15 to 20 days later as one lump sum against a few hundred sub-order IDs, and no human being is going to match those by hand at 10 at night.',
      'The information is not missing. It is all sitting in the report files the seller already downloads — the payment report, the order report, the returns report — spread across tens of thousands of rows in three files that were never meant to be read by a person. Meanwhile the software on offer is either an ERP built for a factory with a full-time ops team, or an accounting package built for a CA closing books at year end. Neither one tells a seller on a Tuesday which of last month’s 96 sub-orders never turned into money.',
      'So we built the narrow thing. Zenvory reads the files you already have, matches every sub-order to what actually landed in your bank, and shows one honest figure per piece. It does not ask for API access. It does not log into your marketplace account. It does not recover money on your behalf — it tells you what to ask for, which sub-order it belongs to, and the date the window shuts. We did not invent reconciliation, and we are not going to pretend a small team in India built something nobody has thought of. We just built it for the seller instead of for the accountant.',
    ],
    who: [
      {
        persona: 'Two people, 400 sarees a month',
        meta: 'Surat · 2 seats',
        body:
          'One person packs and ships, the other handles the courier returns and calls the marketplace when a deduction looks wrong. There is no accountant on the payroll, so the payment report gets opened once a month and mostly gets believed. What changes for them: per-order P&L on 400 pieces, and an alert 72 hours before each claim window shuts — because the claims they lose are the ones they simply forget, not the ones they lose an argument about.',
      },
      {
        persona: 'Ten people, one kurti brand',
        meta: 'Jaipur · 5 to 15 seats',
        body:
          'A packer, a returns clerk, an accountant, a photographer, a small office and roughly 600 live designs across 5 sizes each. Their register and their shelf stop agreeing by the second week of every month, and nobody can say which is wrong. What changes for them: returns and RTO tracked from the day they are marked to the day the piece is back on the shelf, and a stock figure they can open and read line by line instead of arguing about.',
      },
      {
        persona: 'Kids-wear, five job-work vendors',
        meta: 'Tiruppur · 15 seats',
        body:
          'Cutting happens in-house, stitching and printing go out to five vendors, and the pieces come back in lots over three weeks. A lot that goes out at 340 and comes back at 312 is a real ₹ figure, but on paper it is a phone call somebody meant to make. What changes for them: issued quantity held against received quantity per lot per vendor, and a per-piece cost that includes job work instead of pretending it is fabric plus a guess.',
      },
    ],
    notFor:
      'Zenvory is not an accounting package — if you need GST returns filed, books closed and a balance sheet at year end, keep your CA and your Tally. Zenvory sits before all of that and answers a narrower question: what did the marketplace actually pay you, and what is still owed.',
    principles: [
      {
        index: '01',
        title: 'Your reports stay yours',
        body:
          'The files you upload are your business records, not our dataset. They are encrypted in transit and at rest, stored on servers in India, visible only to the seats you invite, and exportable to Excel or deletable in full on any day you choose — including the day you leave.',
      },
      {
        index: '02',
        title: 'An estimate is always labelled an estimate',
        body:
          'When a payout has not landed, profit is calculated on expected fee rates and carries an "est" tag everywhere it appears, in grey, on every screen and every export. The moment the real settlement arrives it overwrites the estimate and the difference is logged, so you always know which rupees are banked and which are still hoped for.',
      },
      {
        index: '03',
        title: 'We never take a cut of recovered money',
        body:
          'Zenvory charges a flat monthly fee and nothing on top. If it finds ₹27,800 you had written off, you keep ₹27,800 — we do not touch your bank account, we do not file on your behalf, and our fee is the same in a month it finds nothing.',
      },
      {
        index: '04',
        title: 'Stock is a ledger, never a typed number',
        body:
          'You cannot type a stock figure into Zenvory, because a typed figure hides the mistake that made it wrong. Every number is the sum of movements — received, sold, returned to shelf, damaged, transferred between godowns — and you can open any figure and read the line that changed it, with the date and the person’s name on it.',
      },
    ],
    where: `Zenvory is built for the way sellers actually work in Surat, Jaipur and Tiruppur — saree and dress material, block-print and kurti, knits and kids-wear. That is where the report formats, the job-work lots, the godown habits and the return volumes we designed against come from. Support runs in Hindi, Gujarati, Tamil and English${
      hasWhatsApp ? ', on WhatsApp' : ''
    }, in the hours you are actually at the shop.`,
  },

  /* ──────────────────────────────────────────────────────────── guides ── */
  // minutes is a NUMBER — render as `{minutes} min read`, mono + tabular-nums.
  guides: {
    eyebrow: 'Guides',
    title: 'Short guides on the money you cannot see from the order screen.',
    lede:
      'Written for sellers, not for accountants — every one of them uses the same report files you already download.',
    note:
      'This is what we are writing now. Each guide goes live on this page as it is finished, and we add new ones regularly — nothing here is reprinted from anywhere else, and nothing is behind a form. Join the list below and each one reaches you the day it goes up.',
    featured: {
      badge: 'Featured',
      category: 'Payments',
      minutes: 11,
      title: 'How to read your marketplace payment report, line by line',
      summary:
        'Open the payment report and you get a wall of columns: sale amount, shipping revenue, commission, fixed fee, collection fee, return shipping, penalty, adjustment, settlement date. Most sellers scroll to the last column and accept it. This guide walks a single sub-order across the whole row, names every fee head in plain language, and shows which columns are charged on a delivered order, which appear only on a return, and which show up weeks later as an adjustment against a completely different order. By the end you will know exactly why a ₹1,04,500 month can bank ₹37,350, and which three columns are worth checking on every single report.',
    },
    items: [
      {
        title: 'RTO or customer return: the difference is worth real money',
        summary:
          'An RTO never reached the customer and a customer return did, and the fee treatment, the shipping charge and the condition of the piece coming back are different in each case. This guide shows how to tell them apart in the returns report, and why counting them together quietly overstates both your stock and your margin.',
        category: 'Returns',
        minutes: 7,
      },
      {
        title: 'Claim windows explained, with the arithmetic',
        summary:
          'A ₹340 short payment noticed on day 12 of a window that closed on day 10 is not a claim, it is a donation. This guide works one real deduction end to end — where the window starts, what evidence you need to attach, and the 11 claims worth ₹9,250 a typical seller lets expire in a quarter.',
        category: 'Claims',
        minutes: 8,
      },
      {
        title: 'What one piece actually costs you',
        summary:
          'Fabric, cutting, job work, thread and trims, packaging, the courier weight slab, and the GST you can and cannot claim back — leave any of them out and your per-piece profit is fiction. This guide builds a true COGS for one kurti from the invoice up, and shows what changes when the same piece comes back as an RTO.',
        category: 'GST',
        minutes: 9,
      },
      {
        title: 'Matching settlements to sub-order IDs without losing your mind',
        summary:
          'One payout covers hundreds of sub-orders and never arrives in the order you shipped them. This guide covers the manual method that works in Excel, where it breaks down past roughly 500 orders a month, and what to do about the rows that match on amount but not on ID.',
        category: 'Payments',
        minutes: 6,
      },
      {
        title: 'Stock counts that stay right when returns come back',
        summary:
          'A return marked in the report and a piece back on the shelf are two separate events, and treating them as one is how a godown drifts by ₹11,300 without anybody touching a thing. This guide sets up a movement ledger that survives returns, damages and transfers between godowns.',
        category: 'Stock',
        minutes: 7,
      },
    ],
    /* The topic filter. It used to be an inert strip of labels with a comment
       explaining that wiring fake filtering "would be a lie about what the page
       does" — which was right about the lie and wrong about the fix: chips that
       look like controls and ignore every click are the lie. They filter now,
       so the label describes what pressing one does. */
    filter: {
      label: 'Filter guides by topic',
      all: 'All',
      // Shown when a topic has nothing in it yet. Reachable by URL — /guides
      // ?topic=Stock survives a reload — so it has to be a real state.
      empty: {
        title: 'Nothing under that topic yet.',
        body: 'It is on the list. Show every guide, or leave your address below and the next one reaches you the day it goes up.',
        cta: 'Show all guides',
      },
    },

    signup: {
      title: 'One email per guide. Nothing else.',
      body:
        'Leave your address and each guide reaches you the day it is published — no digest, no newsletter, no sales sequence.',
      cta: 'Send me the guides',
      micro:
        'We use your address for the guides only. We do not sell or share it, and every email has a one-click unsubscribe.',
      label: 'Email address',
      placeholder: 'you@yourbusiness.in',
      sending: 'Adding you…',
      success: 'You are on the list. The next guide reaches you the day it goes up — nothing else will.',
      error: 'That did not save. Check the address and try once more.',
    },
  },

  /* ─────────────────────────────────────────────────────────── contact ── */
  contact: {
    eyebrow: 'Contact',
    title: 'Ask us anything about your reports, your fees or your claims.',
    // Promising a WhatsApp reply where no WhatsApp line is configured is the
    // one thing worse than not offering one — see lib/site.js.
    lede: hasWhatsApp
      ? 'WhatsApp is answered the same working day, usually within 2 hours. This form is answered within 1 working day, by a person who has read your message.'
      : 'This form is answered within 1 working day, by a person who has read your message — not an autoresponder, and not a sales sequence.',

    /* The page's own headings. Contact.vue used to carry these five strings
       inline, which made it the one page on the site with words of its own. */
    headings: {
      form: 'Send us the details',
      channels: 'Or reach us directly',
      next: 'What happens next',
      languages: 'Ask in whichever is easiest — we answer in all four.',
    },
    form: {
      fields: [
        {
          id: 'name',
          label: 'Your name',
          type: 'text',
          placeholder: 'Rakesh Patel',
          helper: '',
          required: true,
        },
        {
          id: 'business',
          label: 'Business name',
          type: 'text',
          placeholder: 'Devi Textiles',
          helper: 'The name on your GST registration is fine.',
          required: true,
        },
        {
          id: 'city',
          label: 'City',
          type: 'text',
          placeholder: 'Surat',
          helper: 'Helps us put you with someone who knows your cluster and your report formats.',
          required: true,
        },
        {
          id: 'whatsapp',
          label: 'WhatsApp number',
          type: 'tel',
          // Was "10-digit number, without +91", which asked the seller to edit a
          // number they had just pasted from a contact card. Both the page and
          // the server strip the country code themselves now — see lib/phone.js
          // — so the placeholder shows the shape instead of setting a rule.
          placeholder: '98765 43210',
          helper:
            'The fastest way we can reach you. Paste it however it is saved — +91 and spaces are fine. We will not add you to any group or broadcast list.',
          required: true,
        },
        {
          id: 'email',
          label: 'Email',
          type: 'email',
          placeholder: 'you@yourbusiness.in',
          helper: 'Where the written reply goes, and where the GST invoice goes if you sign up later.',
          required: true,
        },
        {
          id: 'marketplaces',
          label: 'Which marketplaces do you sell on?',
          type: 'checkbox',
          placeholder: '',
          helper:
            'Tick all that apply. Zenvory reads Meesho report formats today, and we add formats as sellers send them in — tell us yours and we will say honestly whether it works yet.',
          required: false,
          options: ['Meesho', 'Flipkart', 'Amazon', 'Myntra', 'Ajio', 'My own website', 'Other'],
        },
        {
          id: 'volume',
          label: 'Roughly how many orders a month?',
          type: 'select',
          placeholder: 'Pick a band',
          helper: 'A rough number is fine. It only decides which plan we talk about.',
          required: false,
          options: ['Under 100', '100 – 500', '500 – 2,000', '2,000 – 10,000', 'Over 10,000'],
        },
        {
          id: 'message',
          label: 'What do you want sorted?',
          type: 'textarea',
          placeholder:
            'Last month I shipped ₹1,12,000 and ₹94,000 reached the bank. I cannot find the difference.',
          helper:
            'Figures and sub-order IDs help. Do not paste bank details, passwords or your marketplace login — we never need any of them.',
          required: true,
        },
      ],
      consent: `By sending this you agree that we may reply ${
        hasWhatsApp ? 'on WhatsApp and email' : 'by email'
      }. We do not sell or share your details, and you are not added to any marketing list.`,
      submit: 'Send message',
      sending: 'Sending…',
      // The heading over the error summary. The individual sentences come from
      // the field rules — client-side and server-side both, which now agree.
      errorTitle: 'Check these before sending:',
      successTitle: 'Message received.',
      success: hasWhatsApp
        ? 'A person will reply within 1 working day — check WhatsApp and email both. If it is urgent, send the same details on WhatsApp and we will pick it up today.'
        : `A person will reply within 1 working day, to the email address you gave us. If it is urgent, write to ${SUPPORT_EMAIL} with the same details and we will pick it up today.`,
      error: `That did not send. Check the WhatsApp number and email fields and try once more. If it still fails, write to ${SUPPORT_EMAIL} with the same details and we will take it from there.`,
      // Offered beside the confirmation, because the most common thing a seller
      // wants to do after asking a question is stop waiting and just try it.
      afterSend: {
        body: 'While you wait: run last month’s payment report through it yourself. Nothing to install, no card, and the account stays yours whether or not we ever speak.',
        cta: 'Start free',
        to: '/register',
      },
    },
    // A channel with no route is not a channel. Where a WhatsApp line is not
    // configured the WhatsApp card drops out entirely and the walkthrough falls
    // back to email — nothing here ever renders a link nobody answers.
    channels: [
      hasWhatsApp
        ? {
            kind: 'whatsapp',
            title: 'WhatsApp',
            body: `The fastest route, and the same team that answers inside the app. Send a screenshot of the deduction you are arguing about and we will tell you which fee head it is. ${SITE.hours} — messages sent on Sunday are answered Monday morning.`,
            href: whatsappHref,
            cta: 'Open WhatsApp',
          }
        : null,
      {
        kind: 'email',
        title: 'Email',
        body: `Best for anything with a file attached — a payment report we should look at, a mapping that failed, a GST invoice you need reissued. Write to ${SUPPORT_EMAIL} and you get a reply within 1 working day.`,
        href: emailHref,
        cta: 'Write to us',
      },
      {
        kind: 'walkthrough',
        title: 'Book a 20-minute walkthrough',
        body:
          'Bring last month’s payment report and we will import it on the call, on your screen, with your own numbers. You will see your net profit and your unsettled pile before the 20 minutes are up. Screen share on WhatsApp or Google Meet. No slides.',
        href: hasWhatsApp ? whatsappHref : emailHref,
        cta: hasWhatsApp ? 'Pick a time' : 'Ask for a slot',
      },
    ].filter(Boolean),
    next: [
      {
        index: '01',
        title: 'We read it',
        body: `A person reads your message and replies within 1 working day, ${
          hasWhatsApp ? 'on WhatsApp and email both' : 'to the email address you gave us'
        }. If your question has a straight answer, you get the straight answer in that reply and nothing more.`,
      },
      {
        index: '02',
        title: '20 minutes, your reports',
        body:
          'If it needs a look, we book 20 minutes and import one month of your own files together. You keep the account and the data afterwards whether or not you continue.',
      },
      {
        index: '03',
        title: 'You decide',
        body:
          'You see what that month actually paid you and how much is still unsettled, then you choose a plan or you do not. No card at any point in the first two steps, and no follow-up chain if you go quiet.',
      },
    ],
    languages: ['Hindi', 'Gujarati', 'Tamil', 'English'],
  },
};

export default CONTENT;
