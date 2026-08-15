<?php

namespace App\Services;

/**
 * Validation for the mandatory business setup wizard. Port of services/setup.js.
 *
 * One validator serves both entry points so the rules cannot drift:
 *   POST  /workspace/setup           -> validate($body)
 *   PATCH /workspace/setup/progress  -> validate($body, partial: true)
 *
 * `partial` skips the "this field is required" checks — a half-finished wizard
 * is allowed to save what it has — but every format rule still applies, so
 * malformed values never reach the database.
 *
 * It returns ['values' => …, 'errors' => …]:
 *   values — only the columns that were supplied, already normalised. The keys
 *            come from this file, never from the request body, which is what
 *            makes them safe to build a SET clause from in WorkspaceController.
 *   errors — [field => message], rendered inline by the wizard.
 *
 * This is deliberately a hand-written validator rather than a Laravel
 * FormRequest: the wizard needs the partial/complete split and the exact
 * message strings the client renders, and a FormRequest would answer with
 * Laravel's own 422 envelope instead of the { error, errors, code } shape the
 * client branches on. The two module-level FormRequests that DO fit that mould
 * live in app/Http/Requests.
 */
class SetupValidator
{
    /** The real 15-character GSTIN: state code, PAN, entity number, Z, checksum. */
    public const GSTIN_RE = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/';

    /** Marketplace fee estimate used until the payment report lands. */
    public const DEFAULT_EST_FEE_RATE = 0.22;

    public const MAX_EST_FEE_RATE = 0.6;

    /* Whole-number thresholds. The day windows share the 1–365 range the rest of
       the settings screen already uses; the low-stock point is a quantity. */
    private const NUMBER_FIELDS = [
        'low_stock_default' => ['min' => 1, 'max' => 10000, 'label' => 'Low-stock point'],
        'return_window_days' => ['min' => 1, 'max' => 365, 'label' => 'Return window'],
        'claim_window_days' => ['min' => 1, 'max' => 365, 'label' => 'Claim window'],
    ];

    private static function text($v): string
    {
        return ($v === null) ? '' : trim((string) $v);
    }

    public static function validate(array $body = [], bool $partial = false): array
    {
        $errors = [];
        $values = [];
        $given = static fn (string $key) => array_key_exists($key, $body);

        /* ---- business identity ---- */

        if (!$partial || $given('legal_name')) {
            $legalName = self::text($body['legal_name'] ?? null);
            if ($legalName === '' && !$partial) {
                $errors['legal_name'] = 'Enter the name your business is registered under';
            } elseif (mb_strlen($legalName) > 191) {
                $errors['legal_name'] = 'Keep the legal name under 191 characters';
            } else {
                $values['legal_name'] = $legalName;
            }
        }

        if ($given('gstin')) {
            $gstin = strtoupper(preg_replace('/\s+/', '', self::text($body['gstin'])));
            if ($gstin === '') {
                $values['gstin'] = null; // optional — can be added later in Settings
            } elseif (!preg_match(self::GSTIN_RE, $gstin)) {
                $errors['gstin'] = 'A GSTIN is 15 characters, like 24ABCDE1234F1Z5';
            } else {
                $values['gstin'] = $gstin;
            }
        }

        if ($given('address')) {
            $address = self::text($body['address']);
            if (mb_strlen($address) > 2000) {
                $errors['address'] = 'Keep the address under 2000 characters';
            } else {
                $values['address'] = $address !== '' ? $address : null;
            }
        }

        foreach (['city' => 'City', 'state' => 'State'] as $key => $label) {
            if (!$given($key)) {
                continue;
            }
            $value = self::text($body[$key]);
            if (mb_strlen($value) > 96) {
                $errors[$key] = 'Keep the ' . strtolower($label) . ' under 96 characters';
            } else {
                $values[$key] = $value !== '' ? $value : null;
            }
        }

        /* ---- where you sell ---- */

        if (!$partial || $given('marketplaces')) {
            $raw = $body['marketplaces'] ?? null;
            $slugs = array_column(config('zenvory.marketplaces'), 'slug');

            if ($raw === null) {
                if (!$partial) {
                    $errors['marketplaces'] = 'Pick at least one place you sell';
                }
            } elseif (!is_array($raw)) {
                $errors['marketplaces'] = 'Send the marketplaces as a list';
            } else {
                $picked = array_values(array_unique(array_filter(
                    array_map(static fn ($m) => strtolower(self::text($m)), $raw),
                    static fn ($m) => $m !== ''
                )));
                $unknown = array_values(array_diff($picked, $slugs));

                if ($unknown) {
                    $errors['marketplaces'] = 'Not a marketplace we track: ' . implode(', ', $unknown);
                } elseif (!$picked && !$partial) {
                    $errors['marketplaces'] = 'Pick at least one place you sell';
                } else {
                    $values['marketplaces'] = $picked ? implode(',', $picked) : null;
                }
            }
        }

        if (!$partial || $given('est_fee_rate')) {
            $raw = $body['est_fee_rate'] ?? null;
            if ($raw === null || $raw === '') {
                if (!$partial) {
                    $values['est_fee_rate'] = self::DEFAULT_EST_FEE_RATE;
                }
            } elseif (!is_numeric($raw)) {
                $errors['est_fee_rate'] = 'Enter the fee as a number';
            } else {
                $rate = (float) $raw;
                if ($rate < 0 || $rate > self::MAX_EST_FEE_RATE) {
                    $errors['est_fee_rate'] = 'Fee rate has to be between 0% and 60%';
                } else {
                    $values['est_fee_rate'] = round($rate * 10000) / 10000;
                }
            }
        }

        /* ---- operations ---- */

        foreach (self::NUMBER_FIELDS as $key => $rule) {
            if (!$given($key) || $body[$key] === null || $body[$key] === '') {
                continue;
            }
            $raw = $body[$key];
            if (!is_numeric($raw) || floor((float) $raw) != (float) $raw) {
                $errors[$key] = "{$rule['label']} has to be a whole number";
                continue;
            }
            $n = (int) $raw;
            if ($n < $rule['min'] || $n > $rule['max']) {
                $errors[$key] = "{$rule['label']} has to be between {$rule['min']} and {$rule['max']}";
            } else {
                $values[$key] = $n;
            }
        }

        return ['values' => $values, 'errors' => $errors];
    }
}
