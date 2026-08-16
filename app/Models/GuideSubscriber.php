<?php

namespace App\Models;

/**
 * An address on the guides list.
 *
 * `unsubscribed_at` is set rather than the row being deleted, because a
 * re-subscribe has to be able to tell "never seen" from "left once" — and
 * because an unsubscribe that loses the record would happily re-add the address
 * the next time the form is posted.
 */
class GuideSubscriber extends ZenvoryModel
{
    protected $table = 'guide_subscribers';

    protected $casts = [];

    public function isActive(): bool
    {
        return $this->unsubscribed_at === null;
    }
}
