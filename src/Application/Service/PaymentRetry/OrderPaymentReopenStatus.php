<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Application\Service\PaymentRetry;

enum OrderPaymentReopenStatus: string
{
    /** The abandoned in_progress transaction was moved to an editable state. */
    case Reopened = 'reopened';

    /** The payment method can already be changed — nothing was touched. */
    case AlreadyEditable = 'already_editable';

    /**
     * in_progress, but the gateway may still confirm it: the confirmation window has not
     * elapsed and the gateway does not report a failure — see PaymentReopenLock.
     */
    case StillPending = 'still_pending';

    /** Terminal / money-bearing state (paid, authorized, refunded, …) — never reopened. */
    case NotEditable = 'not_editable';

    /** Unknown order, another customer's order or another sales channel. */
    case NotFound = 'not_found';
}
