<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Booking maintenance mode: when active, the booking form stops taking new
 * bookings from guests. With "Close for Lab Staff & Admin" on as well, those
 * two roles are also kept out of the admin panel (see blocksPanel), leaving
 * the system to Super Admins. Backed by the `settings` key/value table (see
 * Setting) so the Super Admin Settings page can flip it live, with no deploy.
 */
class Maintenance
{
    /** Shown to the people it blocks, so it says nothing about who is exempt. */
    public const PANEL_CLOSED_MESSAGE = 'The system is closed for maintenance. Please try again later.';

    public static function isActive(): bool
    {
        return Setting::get('maintenance_mode', '0') === '1';
    }

    /**
     * Whether Lab Staff and Admin are blocked too ("Close for Lab Staff &
     * Admin" on the Settings page). Stored the other way round, as
     * maintenance_allow_internal (default '1'), because that is how earlier
     * versions saved it; keeping the key means a value already set on a
     * server keeps its meaning after an update.
     */
    public static function closesInternal(): bool
    {
        return Setting::get('maintenance_allow_internal', '1') === '0';
    }

    public static function title(): string
    {
        return Setting::get('maintenance_title') ?: 'Booking Temporarily Unavailable';
    }

    public static function message(): string
    {
        return Setting::get('maintenance_message')
            ?: 'The booking system is currently undergoing maintenance. Please check back later, or contact the lab office directly for urgent requests.';
    }

    /** Subject of the "Email Administrators" notice; last one sent, or a default. */
    public static function emailSubject(): string
    {
        return Setting::get('maintenance_email_subject') ?: 'Booking system maintenance';
    }

    public static function emailBody(): string
    {
        return Setting::get('maintenance_email_body')
            ?: "Hi all,\n\nThe booking system is under maintenance, so new bookings are closed for now. We will let you know when bookings open again.\n\nThank you.";
    }

    /**
     * Whether $user is kept out of the admin panel (refused at sign-in, and
     * signed out on their next click if already in): maintenance mode is on
     * with "Close for Lab Staff & Admin", and they are not a Super Admin.
     */
    public static function blocksPanel(?User $user): bool
    {
        return $user !== null
            && static::isActive()
            && static::closesInternal()
            && ! $user->isSuperAdmin();
    }

    /**
     * This app has no separate login for normal bookers: guests book without
     * signing in, and every signed-in session is a Lab Staff, Admin or Super
     * Admin account. Super admins are the ones running the maintenance, so
     * they can always book.
     */
    public static function blocksBooking(?User $user): bool
    {
        if (! static::isActive()) {
            return false;
        }

        if (! $user) {
            return true;
        }

        if ($user->isSuperAdmin()) {
            return false;
        }

        return static::closesInternal();
    }
}
