<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\TimeBlock;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class BookingCalendar
{
    /**
     * Every ?type= variant events() is ever called with — used to know which
     * cache entries flush() needs to clear.
     */
    private const LAB_TYPES = [null, 'research', 'csl', 'pharma'];

    private const CACHE_TTL_SECONDS = 300;

    /**
     * Date-keyed map of bookings/blocks, mirroring the legacy admin mockup's
     * ALL_BOOKINGS/ALL_BLOCKS-derived event structure.
     *
     * This is called on nearly every page (public home, admin dashboard,
     * admin calendar, schedule-block) and does a full table scan + eager
     * load + per-day PHP expansion every time — expensive and, since none of
     * those pages depend on each other's timing, almost always recomputing
     * an answer some other request already produced seconds ago. Cached for
     * 5 minutes and explicitly flushed by every write path that can change
     * the result (booking store/update/cancel/reassign, time block
     * store/destroy — see flush()), so admins still see changes immediately;
     * the TTL is only a safety net.
     */
    public static function events(?string $labType = null): array
    {
        return Cache::remember(static::cacheKey($labType), self::CACHE_TTL_SECONDS, fn () => static::computeEvents($labType));
    }

    /** What the public home page calendar may show of a booking and of a block. */
    private const PUBLIC_BOOKING_FIELDS = ['subject', 'type', 'status', 'continuous', 'rooms', 'start', 'end'];

    private const PUBLIC_BLOCK_FIELDS = ['title', 'type', 'rooms', 'start', 'end'];

    /**
     * events() trimmed for the public home page, which anyone can open
     * without signing in: when and where a room is taken, never by whom.
     * The full payload put every booking's ref and applicant name in the page
     * source, and the ref was all it took to open that applicant's ticket.
     * An allowlist, so a field added to events() later stays admin-only
     * unless it's added here on purpose.
     */
    public static function publicEvents(): array
    {
        return array_map(function (array $day) {
            foreach (['bookings' => self::PUBLIC_BOOKING_FIELDS, 'blocks' => self::PUBLIC_BLOCK_FIELDS] as $kind => $fields) {
                if (isset($day[$kind])) {
                    $day[$kind] = array_map(fn (array $item) => Arr::only($item, $fields), $day[$kind]);
                }
            }

            return $day;
        }, static::events());
    }

    /**
     * Clears every cached events() variant — call after any write that
     * changes booking status/rooms or time blocks.
     */
    public static function flush(): void
    {
        foreach (self::LAB_TYPES as $labType) {
            Cache::forget(static::cacheKey($labType));
        }
    }

    private static function cacheKey(?string $labType): string
    {
        return 'booking_calendar_events_'.($labType ?? 'all');
    }

    private static function computeEvents(?string $labType): array
    {
        // The calendar only surfaces live bookings — pending (awaiting a
        // decision) and approved (confirmed). Rejected/cancelled ones are not
        // real occupancy, so they never appear on any calendar.
        $bookings = Booking::query()
            ->select(['id', 'ref', 'applicant_name', 'purpose', 'lab_type', 'status', 'booking_date_from', 'booking_date_to', 'start_time', 'end_time', 'is_continuous'])
            ->with('rooms.lab:id,name')
            ->whereIn('status', ['pending', 'approved'])
            ->when($labType, fn ($q) => $q->where('lab_type', $labType))
            ->get();

        $blocks = TimeBlock::query()
            ->when($labType, fn ($q) => $q->where('lab_type', $labType))
            ->get();

        $events = [];

        foreach ($bookings as $booking) {
            $from = $booking->booking_date_from;
            if (! $from) {
                continue;
            }

            // Multi-day (extended) bookings occupy every day in their range, so
            // they appear on each of those days in the calendar — not just day
            // one. A daily booking shows the same window on every day; a
            // continuous run is sliced at midnight instead, so day one reads
            // 12:30–24:00 and the final day 00:00–12:30, which is what makes
            // an overnight run visibly occupy the night. BookingSpan caps the
            // expansion against runaway data.
            $to = $booking->booking_date_to && $booking->booking_date_to->gte($from)
                ? $booking->booking_date_to
                : $from;

            $event = [
                'ref' => $booking->ref,
                'name' => $booking->applicant_name,
                'subject' => $booking->purpose,
                'type' => $booking->lab_type,
                'status' => $booking->status,
                'continuous' => (bool) $booking->is_continuous,
                'rooms' => $booking->rooms->map(fn ($r) => $r->lab?->name)->filter()->implode(', '),
            ];

            $slices = BookingSpan::daySlices(
                $from->format('Y-m-d'),
                $to->format('Y-m-d'),
                $booking->start_time->format('H:i'),
                $booking->end_time->format('H:i'),
                (bool) $booking->is_continuous,
            );

            foreach ($slices as $slice) {
                $events[$slice['date']]['bookings'][] = $event + [
                    'start' => $slice['start'],
                    'end' => $slice['end'],
                ];
            }
        }

        foreach ($blocks as $block) {
            foreach (static::recurDates($block->block_date, $block->recurring) as $date) {
                $events[$date]['blocks'][] = [
                    'title' => $block->title,
                    'purpose' => $block->purpose,
                    'type' => $block->lab_type,
                    'start' => substr((string) $block->start_time, 0, 5),
                    'end' => substr((string) $block->end_time, 0, 5),
                    'rooms' => implode(', ', $block->rooms ?? []),
                    'pic' => $block->pic,
                    'id' => $block->id,
                ];
            }
        }

        // Public holidays are not tied to a lab type, so they ride along in
        // every ?type= variant — and unlike bookings and blocks they create a
        // day's entry outright, since a holiday is worth showing on a date with
        // nothing else on it.
        foreach (PublicHolidays::map() as $date => $holiday) {
            $events[$date]['holiday'] = $holiday;
        }

        return $events;
    }

    /**
     * Mirrors the legacy mockup's getRecurDates(): expands a block into up to 4 date occurrences.
     */
    public static function recurDates($baseDate, string $recurring, int $max = 4): array
    {
        $base = $baseDate instanceof Carbon ? $baseDate : Carbon::parse($baseDate);
        $dates = [$base->format('Y-m-d')];

        if ($recurring === 'none') {
            return $dates;
        }

        $step = $recurring === 'weekly' ? 7 : 14;

        for ($i = 1; $i < $max; $i++) {
            $dates[] = $base->copy()->addDays($step * $i)->format('Y-m-d');
        }

        return $dates;
    }
}
