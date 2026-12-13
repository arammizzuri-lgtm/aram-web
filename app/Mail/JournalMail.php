<?php

namespace App\Mail;

use App\Models\Essay;
use App\Models\Subscriber;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * What a journal reader receives, in their own language: the welcome after the
 * footer's sign-up, or a new essay (sent from the essay's page in the admin).
 * Every one carries the reader's own link to leave the list.
 */
class JournalMail extends Mailable
{
    public const TEXT = [
        'welcome_subject' => ['Welcome to the Aram Mizuri journal', 'بەخێربێیت بۆ ڕۆژنامەی ئارام مزووری', 'أهلاً بك في مجلة آرام مزوري'],
        'welcome_title' => ['Thank you for signing up', 'سوپاس بۆ بەشداربوونت', 'شكراً لاشتراكك'],
        'welcome_text' => [
            'About once a month we will send you our new essays on Kurdish architecture and news from our sites. Nothing else.',
            'نزیکەی مانگی جارێک وتارە نوێیەکانمان لەسەر تەڵارسازیی کوردی و هەواڵی کارگەکانمانت بۆ دەنێرین. هیچی تر.',
            'سنرسل إليك مرة في الشهر تقريباً مقالاتنا الجديدة عن العمارة الكوردية وأخبار مواقعنا. لا شيء غير ذلك.',
        ],
        'welcome_button' => ['Read the journal', 'ڕۆژنامەکە بخوێنەوە', 'اقرأ المجلة'],
        'kicker' => ['New in the journal', 'نوێ لە ڕۆژنامەدا', 'جديد في المجلة'],
        'essay_button' => ['Read the essay', 'وتارەکە بخوێنەوە', 'اقرأ المقال'],
        'why' => [
            'You receive this because you signed up on arammizuri.com.',
            'ئەمەت بۆ دێت چونکە لە arammizuri.com بەشداریت کردووە.',
            'تصلك هذه الرسالة لأنك اشتركت في arammizuri.com.',
        ],
        'leave' => ['Unsubscribe', 'دەرچوون لە لیستەکە', 'إلغاء الاشتراك'],
        'brand' => ['ARAM MIZURI · JOURNAL', 'ئارام مزووری · ڕۆژنامە', 'آرام مزوري · المجلة'],
    ];

    public function __construct(public Subscriber $reader, public ?Essay $essay = null) {}

    public static function t(string $key, string $lang): string
    {
        return self::TEXT[$key][['en' => 0, 'ku' => 1, 'ar' => 2][$lang] ?? 0];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->essay
            ? $this->essay->tr('title', $this->reader->lang)
            : self::t('welcome_subject', $this->reader->lang));
    }

    /** Mail apps show their own "Unsubscribe" button from these (one click, RFC 8058). */
    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->reader->unsubscribeUrl().'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        $lang = $this->reader->lang;
        $e = $this->essay;
        // the essay's link-preview picture in the reader's language (tools/journal/og.mjs), else the English one
        $image = null;
        foreach ($e ? [$lang, 'en'] : [] as $l) {
            if (is_file(public_path("images/journal/{$e->slug}-{$l}.jpg"))) {
                $image = url("images/journal/{$e->slug}-{$l}.jpg");
                break;
            }
        }

        return new Content(view: 'mail.journal', with: [
            'lang' => $lang,
            'title' => $e ? $e->tr('title', $lang) : self::t('welcome_title', $lang),
            'text' => $e ? $e->tr('summary', $lang) : self::t('welcome_text', $lang),
            'kicker' => $e ? self::t('kicker', $lang) : null,
            'image' => $image,
            'button' => self::t($e ? 'essay_button' : 'welcome_button', $lang),
            'link' => $e ? $e->url($lang) : site_url('/journal', $lang),
            'leaveUrl' => $this->reader->unsubscribeUrl(),
        ]);
    }
}
