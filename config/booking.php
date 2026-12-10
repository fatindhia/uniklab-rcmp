<?php

// Which CSL rooms each discipline may be booked in. The keys double as the
// discipline dropdown's options (and its display order); the values are lab
// names exactly as seeded in the labs table.
$cslDisciplineRooms = [
    'Medical' => ['Physiko Room', 'Mock Ward', 'Room 6', 'Room 7'],
    'Surgical' => ['Room 1', 'Room 2', 'Room 3', 'Room 4', 'Room 9', 'Room 10', 'Room 11', 'Room 12'],
    'O&G' => ['Mock Ward', 'Room 6', 'Room 7'],
    'Primary Care' => ['Mock Ward', 'Room 7', 'Discussion Room'],
    'Anesthesiology' => ['Mock Ward', 'Room 7'],
    'Orthopedic' => ['Mock Ward', 'Room 5', 'Room 6', 'Room 7'],
    'Paediatric' => ['Discussion Room', 'Room 7'],
    'Ophthalmology' => ['Room 6', 'Room 8'],
    'ICE Module' => ['Room 5', 'Room 6', 'Room 7', 'Discussion Room'],
    'BCC Surgery' => ['Room 1', 'Room 3', 'Room 9', 'Room 10'],
    'BCC Medicine' => ['Room 6', 'Room 7', 'Room 8'],
    'ILA' => ['Room 7', 'Room 8'],
    'IPE' => ['Simulation Room', 'Mock Ward'],
    'Nursing' => ['Mock Ward'],
    'Midwifery' => ['Room 7', 'Simulation Room', 'Mock Ward'],
    'Physiotherapy' => ['Mock Ward'],
];

return [
    'work_start' => '08:00',
    'work_end' => '17:00',
    'min_booking_minutes' => 60,

    // Applicant email must end in one of these two domains. Student emails are
    // checked first since the student domain is a subdomain of the staff one.
    'staff_email_domain' => 'unikl.edu.my',
    'student_email_domain' => 's.unikl.edu.my',

    'staff_roles' => ['Staff', 'Lecturer', 'Clinical Instructor'],
    'student_roles' => ['Year 1', 'Year 2', 'Year 3', 'Year 4', 'Year 5', 'Postgraduate'],

    // Pharma bookings are restricted to these applicant roles (staff domain only).
    'pharma_allowed_roles' => ['Staff', 'Lecturer', 'Clinical Instructor'],

    // Equipment (research) lab bookings are restricted to these applicant roles
    // (spans both the student and staff domains, unlike pharma_allowed_roles).
    'research_allowed_roles' => ['Postgraduate', 'Lecturer'],

    // Max number of additional pax (beyond the applicant) that can be listed
    // for equipment/CSL "more than you" bookings.
    'pax_max' => 30,

    // Research & Development labs: 08:00-17:00, any day of the week. Weekends
    // are open per room, not globally — a room with labs.weekends_allowed = 0
    // stays weekday-only (see Lab::$fillable). A handful of individual
    // equipment items (see lab_equipment.special_conditions_note) still carry
    // their own Mon-Thu-only / narrower-window restrictions.
    'research' => [
        'weekday_start' => '08:00',
        'weekday_end' => '17:00',
        'pax_min' => 1,
        'pax_max' => 30,
    ],

    // Pharma labs: weekday evenings after regular classes, or daytime on weekends.
    'pharma' => [
        'weekday_start' => '17:00',
        'weekday_end' => '21:00',
        'weekend_start' => '08:00',
        'weekend_end' => '17:00',
    ],

    // CSL labs: general 08:00-17:00 window, must be booked in advance with a buffer
    // between sessions in the same room.
    'csl' => [
        'day_start' => '08:00',
        'day_end' => '17:00',
        'weekdays_only' => true,
        'advance_working_days' => 1,
        'buffer_minutes' => 30,
    ],

    // Malaysian public holidays surfaced on the calendars and warned about on
    // the booking form. There is no official government API for these
    // (data.gov.my only publishes Data Catalogue, OpenDOSM, Transport and
    // Weather), so this points at a community service. Nothing on a page render
    // ever calls it — only the holidays:sync command does, and
    // App\Support\PublicHolidays falls back to a bundled snapshot if it is
    // unreachable. The Perak state code returns federal *and* state holidays
    // merged, so one call per year covers RCMP.
    'holidays' => [
        'api_url' => env('HOLIDAY_API_URL', 'https://malaysia-holiday.dydxsoft.my/api/v1/holidays'),
        'state' => env('HOLIDAY_STATE', 'PRK'),
    ],

    'csl_session_types' => [
        'Teaching session', 'Practice session', 'Revision', 'OSCE / Assessment', 'Simulation / Emergency drill',
    ],

    'csl_disciplines' => array_keys($cslDisciplineRooms),

    'csl_discipline_rooms' => $cslDisciplineRooms,

    // Package-based disciplines: the whole set of rooms listed above is booked
    // together, so the applicant never picks rooms individually — selecting the
    // discipline reserves every one of its rooms. Every other discipline lets
    // the applicant pick any subset of its rooms.
    'csl_package_disciplines' => ['Surgical', 'BCC Surgery', 'BCC Medicine', 'IPE'],

    // Anti-abuse limits on the public pages, which need no sign-in. A pending
    // booking already holds its room, and every booking emails the applicant
    // and the lab's staff, so an unlimited form would let a script reserve
    // every room or flood inboxes. Only successful bookings count, so an
    // applicant fixing validation errors is never held back. The IP limit is
    // shared by everyone behind the same campus network address, hence the
    // generous number; raise it in .env if a busy morning ever hits it.
    'submit_limit_per_ip' => (int) env('BOOKING_SUBMIT_LIMIT_PER_IP', 20),
    'submit_limit_per_ip_minutes' => 10,
    'submit_limit_per_email' => (int) env('BOOKING_SUBMIT_LIMIT_PER_EMAIL', 10),
    'submit_limit_per_email_minutes' => 60,

    // Check Booking: wrong reference + email pairs allowed per IP before
    // searching pauses. Successful lookups are never counted.
    'lookup_failure_limit' => (int) env('BOOKING_LOOKUP_FAILURE_LIMIT', 10),
    'lookup_failure_minutes' => 10,
];
