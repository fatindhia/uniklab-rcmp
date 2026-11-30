@extends('layouts.admin')

@section('content')
    <style>
        .set-intro { margin: 4px 0 22px; max-width: 62ch; color: var(--muted); }

        .set-card { padding: 24px 26px; }
        .set-card-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 6px; }
        .set-card-head h2 { margin: 0; font-size: 1.08rem; display: flex; align-items: center; gap: 10px; }
        .set-card-desc { color: var(--muted); font-size: 0.88rem; max-width: 62ch; margin: 6px 0 0; }

        .set-status-pill { display: inline-flex; align-items: center; gap: 7px; padding: 7px 14px; border-radius: 999px; font-size: 0.8rem; font-weight: 800; white-space: nowrap; flex-shrink: 0; }
        .set-status-pill::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: currentColor; }
        .set-status-pill--open { background: rgba(47,138,82,.14); color: #1c6b39; }
        .set-status-pill--maint { background: rgba(192,57,43,.14); color: #9c2c22; }

        .set-divider { height: 1px; background: var(--line); margin: 20px 0; }

        .set-toggle-row { display: flex; align-items: flex-start; justify-content: space-between; gap: 20px; padding: 14px 0; }
        .set-toggle-row + .set-toggle-row { border-top: 1px solid var(--line); }
        .set-toggle-text strong { display: block; font-size: 0.92rem; }
        .set-toggle-text span { display: block; font-size: 0.82rem; color: var(--muted); margin-top: 3px; max-width: 54ch; }

        .set-switch { position: relative; display: inline-flex; align-items: center; flex-shrink: 0; cursor: pointer; margin-top: 2px; }
        .set-switch input { position: absolute; opacity: 0; width: 0; height: 0; }
        .set-switch-track { position: relative; width: 46px; height: 26px; border-radius: 999px; background: var(--line); transition: background .18s ease; }
        .set-switch-track::after { content: ''; position: absolute; top: 3px; left: 3px; width: 20px; height: 20px; border-radius: 50%; background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,.25); transition: transform .18s ease; }
        .set-switch input:checked + .set-switch-track { background: #2f8a52; }
        .set-switch input:checked + .set-switch-track::after { transform: translateX(20px); }
        .set-switch input:focus-visible + .set-switch-track { outline: 2px solid var(--brand); outline-offset: 2px; }

        .set-fields { display: grid; gap: 14px; margin-top: 16px; }
        .set-field { display: grid; gap: 5px; }
        .set-field span.lbl { font-size: .72rem; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); font-weight: 700; }
        .set-field input, .set-field textarea {
            /* Same latent issue as the labs/staff modals: without these a control
               keeps its intrinsic width and can push past its container. */
            width: 100%; min-width: 0; box-sizing: border-box;
            padding: 11px 13px; border-radius: var(--radius-sm); border: 1.5px solid var(--line);
            font-family: inherit; font-size: .9rem; color: var(--ink); background: var(--bg);
            transition: border-color .15s ease, box-shadow .15s ease, background .15s ease;
        }
        .set-field textarea { min-height: 88px; resize: vertical; line-height: 1.5; }
        .set-email-fields { margin: 0 0 14px; padding: 16px; border-radius: var(--radius-sm); background: rgba(125,145,148,.08); }
        .set-email-fields[hidden] { display: none; }
        .set-field input:focus, .set-field textarea:focus { outline: none; border-color: var(--brand); background: #fff; box-shadow: 0 0 0 3px rgba(125,145,148,.14); }

        .set-card-foot { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-top: 22px; padding-top: 18px; border-top: 1px solid var(--line); }

        @media (max-width: 640px) {
            .set-toggle-row { flex-direction: column; }
            .set-card-foot { flex-direction: column; align-items: stretch; }
            .set-card-foot .button { width: 100%; }
        }
        /* Below 16px, iOS Safari zooms the page in on focus and never zooms
           back out. This page sets its own control size, and its <style>
           block loads after admin.css, so the override has to live here. */
        @media (max-width: 900px) {
            .set-field input, .set-field textarea { font-size: 16px; }
        }
    </style>

    <p class="set-intro">Central control panel for platform-wide configuration. Changes here take effect immediately across the entire booking system.</p>

    <form method="POST" action="{{ route('admin.settings.update') }}">
        @csrf
        @method('PATCH')

        <div class="card set-card">
            <div class="set-card-head">
                <h2>🛠️ Booking Maintenance Mode</h2>
                <span class="set-status-pill {{ $settings['maintenance_mode'] ? 'set-status-pill--maint' : 'set-status-pill--open' }}" id="maintStatusPill">
                    {{ $settings['maintenance_mode'] ? '● Maintenance Active' : '● Bookings Open' }}
                </span>
            </div>
            <p class="set-card-desc">Temporarily close the public booking system. While active, students, lecturers, researchers, and external applicants cannot submit new bookings — they'll see the maintenance message below instead of the booking form.</p>

            <div class="set-divider"></div>

            <div class="set-toggle-row">
                <div class="set-toggle-text">
                    <strong>Enable Maintenance Mode</strong>
                    <span>Closes the booking form to new bookings from the public (students, lecturers, researchers and external applicants). Bookings already made are not affected.</span>
                </div>
                <label class="set-switch">
                    <input type="checkbox" name="maintenance_mode" id="maintenance_mode" value="1" {{ $settings['maintenance_mode'] ? 'checked' : '' }}>
                    <span class="set-switch-track" aria-hidden="true"></span>
                </label>
            </div>

            <div class="set-toggle-row">
                <div class="set-toggle-text">
                    <strong>Close for Lab Staff &amp; Admin</strong>
                    <span>Lab Staff and Admin are signed out and can't sign in or make bookings. Only Super Admins can use the system. Only applies while Maintenance Mode is on.</span>
                </div>
                <label class="set-switch">
                    <input type="checkbox" name="maintenance_close_internal" id="maintenance_close_internal" value="1" {{ $settings['maintenance_close_internal'] ? 'checked' : '' }}>
                    <span class="set-switch-track" aria-hidden="true"></span>
                </label>
            </div>

            {{-- A one-off action, not a stored setting: it starts off on every
                 page load, so an unrelated save later never re-sends it. --}}
            <div class="set-toggle-row">
                <div class="set-toggle-text">
                    <strong>Email Administrators</strong>
                    <span>When you save, email the subject and message below to every active Lab Staff and Admin account ({{ $noticeRecipientCount }} {{ str('account')->plural($noticeRecipientCount) }}). Super Admins are not emailed.</span>
                </div>
                <label class="set-switch">
                    <input type="checkbox" name="notify_administrators" id="notify_administrators" value="1" {{ old('notify_administrators') ? 'checked' : '' }}>
                    <span class="set-switch-track" aria-hidden="true"></span>
                </label>
            </div>

            <div class="set-fields set-email-fields" id="notifyFields" {{ old('notify_administrators') ? '' : 'hidden' }}>
                <label class="set-field">
                    <span class="lbl">Email — Subject</span>
                    <input type="text" name="maintenance_email_subject" maxlength="150" value="{{ old('maintenance_email_subject', $settings['maintenance_email_subject']) }}">
                </label>
                <label class="set-field">
                    <span class="lbl">Email — Message</span>
                    <textarea name="maintenance_email_body" maxlength="5000" rows="6">{{ old('maintenance_email_body', $settings['maintenance_email_body']) }}</textarea>
                </label>
            </div>

            <div class="set-divider"></div>

            <div class="set-fields">
                <label class="set-field">
                    <span class="lbl">Maintenance Message — Title</span>
                    <input type="text" name="maintenance_title" maxlength="150" required value="{{ old('maintenance_title', $settings['maintenance_title']) }}">
                </label>
                <label class="set-field">
                    <span class="lbl">Maintenance Message — Description</span>
                    <textarea name="maintenance_message" maxlength="2000" required>{{ old('maintenance_message', $settings['maintenance_message']) }}</textarea>
                </label>
            </div>

            <div class="set-card-foot">
                <span class="muted" style="font-size:.8rem;">This message is shown to blocked visitors on the booking page.</span>
                <button type="submit" class="button button-primary">💾 Save Changes</button>
            </div>
        </div>
    </form>

    <script>
        // Additive only: live-preview the status pill as the toggle is
        // flipped (before Save is even clicked), and require an explicit
        // confirmation only when switching maintenance ON — flipping it back
        // off to restore service should never be slowed down by a prompt.
        (function () {
            var toggle = document.getElementById('maintenance_mode');
            var pill = document.getElementById('maintStatusPill');
            if (!toggle || !pill) return;

            var initiallyOn = toggle.checked;

            function paint() {
                if (toggle.checked) {
                    pill.className = 'set-status-pill set-status-pill--maint';
                    pill.textContent = '● Maintenance Active';
                } else {
                    pill.className = 'set-status-pill set-status-pill--open';
                    pill.textContent = '● Bookings Open';
                }
            }

            toggle.addEventListener('change', function () {
                if (toggle.checked && !initiallyOn) {
                    // Untick immediately and only re-tick once confirmed —
                    // the dialog is async, so the switch can't be left showing
                    // "on" while the admin is still deciding.
                    toggle.checked = false;
                    paint();

                    confirmAction({
                        title: 'Enable maintenance mode?',
                        text: 'Normal users will immediately be unable to submit new bookings.',
                        confirmText: 'Enable',
                        danger: true,
                    }).then(function (ok) {
                        if (!ok) return;
                        toggle.checked = true;
                        paint();
                    });

                    return;
                }
                paint();
            });
        })();

        // Same pattern for closing the panel to Lab Staff & Admin: it signs
        // people out mid-task, so turning it on asks first; off never does.
        (function () {
            var toggle = document.getElementById('maintenance_close_internal');
            if (!toggle) return;

            var initiallyOn = toggle.checked;

            toggle.addEventListener('change', function () {
                if (!toggle.checked || initiallyOn) return;

                toggle.checked = false;

                confirmAction({
                    title: 'Close the system to Lab Staff & Admin?',
                    text: 'Once saved, anyone signed in as Lab Staff or Admin is signed out on their next click, and only Super Admins can sign in until you turn this off.',
                    confirmText: 'Close it',
                    danger: true,
                }).then(function (ok) {
                    if (ok) toggle.checked = true;
                });
            });
        })();

        // Show the email subject/message only while "Email Administrators"
        // is ticked, and only require them then: a hidden required field
        // would block the form with an error the admin can't see.
        (function () {
            var notify = document.getElementById('notify_administrators');
            var fields = document.getElementById('notifyFields');
            if (!notify || !fields) return;

            function sync() {
                fields.hidden = !notify.checked;
                fields.querySelectorAll('input, textarea').forEach(function (el) {
                    el.required = notify.checked;
                });
            }

            notify.addEventListener('change', sync);
            sync();
        })();
    </script>
@endsection
