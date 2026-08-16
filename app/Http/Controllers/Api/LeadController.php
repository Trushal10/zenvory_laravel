<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\StoreLeadRequest;
use App\Http\Requests\SubscribeGuidesRequest;
use App\Support\Helpers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The two things the public marketing site collects.
 *
 * Both endpoints are unauthenticated by necessity — the whole point is that the
 * person does not have an account yet — so they are the only writes in this API
 * that a stranger can reach. Three things hold that open door in shape, and all
 * three matter:
 *
 *   1. `throttle` on the routes (routes/api.php), keyed by IP.
 *   2. A honeypot field on both requests, rejected in validation rather than
 *      here, so a bot gets the same 422 shape a fat-fingered human does and
 *      learns nothing from the difference.
 *   3. Nothing is echoed back. The response carries a message and no submitted
 *      values, so neither endpoint can be used as a reflector.
 *
 * Neither handler extends the authenticated helpers on ApiController — there is
 * no user and no workspace on these requests, and reaching for either would
 * throw a 401 at a form that is working exactly as intended. It extends the base
 * so the class sits with its siblings and inherits the same error contract.
 */
class LeadController extends ApiController
{
    /**
     * POST /leads — an enquiry from /contact.
     *
     * Always answers 201 with the same body. Whether the row was the first from
     * this address or the fifth is deliberately not distinguishable from
     * outside: the reply is a promise that a person will read it, and that is
     * true either way.
     */
    public function store(StoreLeadRequest $request)
    {
        $data = $request->validated();

        $id = Helpers::uid('lead');
        $now = Helpers::now();

        DB::insert(
            'INSERT INTO leads
               (id, name, business, city, whatsapp, email, marketplaces, volume, message,
                source, status, ip, user_agent, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id,
                trim($data['name']),
                trim($data['business']),
                trim($data['city']),
                $data['whatsapp'],
                $data['email'],
                /* Comma-separated, the shape workspaces.marketplaces uses, so it
                   reads back through the same Helpers::splitCsvList(). */
                implode(',', array_map('trim', $data['marketplaces'] ?? [])) ?: null,
                $data['volume'] ?? null,
                trim($data['message']),
                'contact',
                'new',
                $request->ip(),
                mb_substr((string) $request->userAgent(), 0, 512) ?: null,
                $now,
                $now,
            ]
        );

        /* A lead that reaches the database but nobody's inbox is a lost sale, so
           it is worth a log line even on the happy path — the operator's cue to
           wire a notification here (mail, WhatsApp Business API, a Slack hook)
           without having to find this handler first. */
        Log::info('zenvory.lead.received', ['id' => $id, 'city' => $data['city']]);

        return response()->json([
            'ok' => true,
            'id' => $id,
        ], 201);
    }

    /**
     * POST /leads/subscribe — an address for the guides list.
     *
     * Idempotent, and quiet about which branch it took. An address already on
     * the list gets the same 201 as a new one, because telling a stranger
     * "that address is already subscribed" turns the form into an oracle for
     * whether a given person reads these guides.
     *
     * A returning address that had unsubscribed is re-activated: they have just
     * asked to be on the list again, on the same form that offers the one-click
     * unsubscribe.
     */
    public function subscribe(SubscribeGuidesRequest $request)
    {
        $email = $request->validated()['email'];
        $now = Helpers::now();

        $existing = DB::selectOne('SELECT id FROM guide_subscribers WHERE email = ?', [$email]);

        if ($existing) {
            DB::update(
                'UPDATE guide_subscribers SET unsubscribed_at = NULL, updated_at = ? WHERE id = ?',
                [$now, $existing->id]
            );
        } else {
            DB::insert(
                'INSERT INTO guide_subscribers (id, email, source, ip, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [Helpers::uid('sub'), $email, 'guides', $request->ip(), $now, $now]
            );
        }

        return response()->json(['ok' => true], 201);
    }

    /**
     * GET /leads/unsubscribe — the one-click link the guides emails carry.
     *
     * Marks the address as gone and answers plain JSON; the mailer builds the
     * link. Deliberately does not 404 on an unknown address, for the same reason
     * subscribe() does not: the response must not reveal who is on the list.
     */
    public function unsubscribe(Request $request)
    {
        $email = strtolower(trim((string) $request->query('email', '')));

        if ($email !== '') {
            DB::update(
                'UPDATE guide_subscribers SET unsubscribed_at = ?, updated_at = ?
                 WHERE email = ? AND unsubscribed_at IS NULL',
                [Helpers::now(), Helpers::now(), $email]
            );
        }

        return response()->json(['ok' => true]);
    }
}
