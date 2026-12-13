<?php

namespace App\Support;

use App\Mail\JournalMail;
use App\Models\Essay;
use App\Models\Subscriber;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends the journal to its readers, through the same mailbox as the studio's
 * alerts (StudioMail). A failed e-mail is logged and counted, never thrown:
 * signing up must work whether or not the welcome gets out.
 */
class JournalReaders
{
    public static function send(Subscriber $reader, ?Essay $essay = null): bool
    {
        try {
            $mail = (new JournalMail($reader, $essay))->from(StudioMail::fromAddress(), 'Aram Mizuri Architecture');
            StudioMail::mailer()->to($reader->email)->send($mail);

            return true;
        } catch (Throwable $e) {
            Log::warning("Journal e-mail to reader {$reader->id} could not be sent: ".$e->getMessage());

            return false;
        }
    }

    /**
     * The essay to every reader, each in their own language; remembers when it went.
     * shortcut: sends one by one while the admin waits, fine for a few hundred readers; move to a queue past that.
     *
     * @return array{sent: int, failed: int}
     */
    public static function sendEssay(Essay $essay): array
    {
        $sent = $failed = 0;
        foreach (Subscriber::orderBy('id')->cursor() as $reader) {
            self::send($reader, $essay) ? $sent++ : $failed++;
        }
        $essay->forceFill(['extras' => array_merge((array) $essay->extras, ['mailed_at' => now()->toIso8601String(), 'mailed_to' => $sent])])->saveQuietly();

        return ['sent' => $sent, 'failed' => $failed];
    }
}
