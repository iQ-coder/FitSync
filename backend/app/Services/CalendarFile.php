<?php

namespace App\Services;

use App\Models\Booking;

/** An iCalendar (.ics) file for one booking; phones and computers offer to add it to the calendar. */
class CalendarFile
{
    public static function forBooking(Booking $b): string
    {
        $stamp = fn ($time) => $time->copy()->utc()->format('Ymd\THis\Z');
        $place = $b->session_mode === 'online'
            ? 'FitSync video session'
            : implode(', ', array_filter([$b->slot?->room, $b->gym?->name, ($b->gym ?? $b->trainer ?? $b->nutritionist)?->location]));
        $notes = implode("\n", array_filter([
            $b->slot?->what_to_bring ? "Bring: {$b->slot->what_to_bring}" : null,
            $b->session_mode === 'online' ? 'Open FitSync > My Bookings to join the video.' : null,
        ]));

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//FitSync//Bookings//EN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            // The same UID again updates the event instead of adding a second one.
            "UID:booking-{$b->booking_id}@fitsync",
            'DTSTAMP:'.$stamp(now()),
            // Grows when the session is moved, so calendars take the new time.
            'SEQUENCE:'.max(0, ($b->updated_at ?? now())->getTimestamp() - ($b->created_at ?? now())->getTimestamp()),
            'DTSTART:'.$stamp($b->scheduled_at),
            'DTEND:'.$stamp($b->ends_at),
            'SUMMARY:'.self::escape($b->displayName()),
            ...($place !== '' ? ['LOCATION:'.self::escape($place)] : []),
            ...($notes !== '' ? ['DESCRIPTION:'.self::escape($notes)] : []),
            'BEGIN:VALARM',
            'ACTION:DISPLAY',
            'TRIGGER:-PT1H',
            'DESCRIPTION:'.self::escape($b->displayName()),
            'END:VALARM',
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $text);
    }

    /** Lines may be at most 75 bytes; continuation lines start with a space. Never splits a letter. */
    private static function fold(string $line): string
    {
        $out = '';
        while (strlen($line) > 73) {
            $part = mb_strcut($line, 0, 73, 'UTF-8');
            $out .= $part."\r\n ";
            $line = substr($line, strlen($part));
        }

        return $out.$line;
    }
}
