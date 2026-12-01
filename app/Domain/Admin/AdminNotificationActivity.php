<?php

namespace App\Domain\Admin;

/** How a Notification relates to the current mutation's Activity context. */
enum AdminNotificationActivity
{
    /** A successful ordinary edit uses its canonical Activity presentation. */
    case Canonical;

    /** A confirmed action outcome retains its authored summary and all recorded Activity. */
    case ActionSummary;

    /** A separate system message must neither consume nor discard the action's Activity. */
    case Independent;
}
