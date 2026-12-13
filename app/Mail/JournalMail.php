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
        'welcome_subject' => ['Welcome to the journal of Architect Aram Mizuri', 'بەخێربێیت بۆ ڕۆژنامەی تەڵارساز ئارام مزووری', 'أهلاً بك في مجلة المعماري آرام مزوري'],
        'welcome_kicker' => ['Welcome', 'بەخێربێیت', 'أهلاً بك'],
        'welcome_title' => ['You are now a subscriber to the journal', 'ئێستا بەشداربووی ڕۆژنامەکەیت', 'أنت الآن مشترك في المجلة'],
        'welcome_text' => [
            'Thank you for subscribing. This journal is where Architect Aram Mizuri publishes his research, articles, architectural opinions and ideas, and shares them with the people who subscribe to it.',
            'سوپاس بۆ بەشداربوونت. ئەم ڕۆژنامەیە ئەو شوێنەیە کە تەڵارساز ئارام مزووری لێکۆڵینەوە و وتار و بۆچوون و بیرۆکە تەڵارسازییەکانی تێدا بڵاو دەکاتەوە و لەگەڵ بەشداربووانی ڕۆژنامەکەی هاوبەشیان دەکات.',
            'شكراً لاشتراكك. هذه المجلة هي المكان الذي ينشر فيه المعماري آرام مزوري أبحاثه ومقالاته وآراءه وأفكاره المعمارية، ويشاركها مع مشتركي مجلته.',
        ],
        'welcome_promise' => [
            'From today, everything he publishes in the journal will come straight to this inbox, about once a month. Nothing else.',
            'لە ئەمڕۆوە، هەموو ئەو بابەتانەی لە ڕۆژنامەکەدا بڵاویان دەکاتەوە ڕاستەوخۆ دەگەنە ئەم ئیمەیڵە، نزیکەی مانگی جارێک. هیچی تر.',
            'من اليوم، سيصل إلى هذا البريد كل ما ينشره في المجلة، مرة في الشهر تقريباً. لا شيء غير ذلك.',
        ],
        'welcome_list' => ['What you will receive', 'ئەوەی بۆت دێت', 'ما الذي سيصلك'],
        'welcome_items' => [
            [['Research', 'Studies of buildings, energy and cities in Kurdistan, with their sources and figures.'],
                ['Articles', 'Essays on Kurdish architecture: its history, its houses and its places.'],
                ['Architectural opinions', 'His view on how we build today, and how we could build better.'],
                ['Ideas', 'Proposals for homes, streets and places across Kurdistan.']],
            [['لێکۆڵینەوە', 'توێژینەوە لەسەر بینا و وزە و شارەکانی کوردستان، بە سەرچاوە و ژمارەکانیانەوە.'],
                ['وتار', 'نووسین لەسەر تەڵارسازیی کوردی: مێژوو و خانوو و شوێنەکانی.'],
                ['بۆچوونی تەڵارسازی', 'بۆچوونی ئەو لەسەر ئەوەی ئەمڕۆ چۆن بنیات دەنێین، و چۆن دەتوانین باشتر بنیات بنێین.'],
                ['بیرۆکە', 'پێشنیار بۆ ماڵ و شەقام و شوێنەکان لە سەرانسەری کوردستان.']],
            [['الأبحاث', 'دراسات عن المباني والطاقة والمدن في كوردستان، بمصادرها وأرقامها.'],
                ['المقالات', 'كتابات عن العمارة الكوردية: تاريخها وبيوتها وأماكنها.'],
                ['الآراء المعمارية', 'رأيه في طريقة بنائنا اليوم، وكيف يمكن أن نبني أفضل.'],
                ['الأفكار', 'مقترحات لبيوت وشوارع وأماكن في أنحاء كوردستان.']],
        ],
        'welcome_latest' => ['Latest in the journal', 'دوایین بابەتەکانی ڕۆژنامە', 'أحدث ما في المجلة'],
        'welcome_button' => ['Visit the journal', 'سەردانی ڕۆژنامەکە بکە', 'زُر المجلة'],
        'signature' => ['Aram Mizuri', 'ئارام مزووری', 'آرام مزوري'],
        'signature_role' => ['Architect · Erbil, Kurdistan', 'تەڵارساز · هەولێر، کوردستان', 'معماري · أربيل، كوردستان'],
        'kicker' => ['New in the journal', 'نوێ لە ڕۆژنامەدا', 'جديد في المجلة'],
        'essay_button' => ['Read the essay', 'وتارەکە بخوێنەوە', 'اقرأ المقال'],
        'essay_by' => ['By Architect Aram Mizuri', 'نووسینی تەڵارساز ئارام مزووری', 'بقلم المعماري آرام مزوري'],
        'essay_more' => ['Also in the journal', 'هەروەها لە ڕۆژنامەدا', 'أيضاً في المجلة'],
        'why' => [
            'You receive this because you signed up on arammizuri.com.',
            'ئەمەت بۆ دێت چونکە لە arammizuri.com بەشداریت کردووە.',
            'تصلك هذه الرسالة لأنك اشتركت في arammizuri.com.',
        ],
        'leave' => ['Unsubscribe', 'دەرچوون لە لیستەکە', 'إلغاء الاشتراك'],
        'brand' => ['ARAM MIZURI · JOURNAL', 'ئارام مزووری · ڕۆژنامە', 'آرام مزوري · المجلة'],
    ];

    public function __construct(public Subscriber $reader, public ?Essay $essay = null) {}

    public static function t(string $key, string $lang): string|array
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

        return new Content(view: $e ? 'mail.journal' : 'mail.journal-welcome', with: [
            'lang' => $lang,
            'title' => $e ? $e->tr('title', $lang) : self::t('welcome_title', $lang),
            'text' => $e ? $e->tr('summary', $lang) : self::t('welcome_text', $lang),
            'kicker' => $e ? self::t('kicker', $lang) : null,
            'image' => $image,
            'button' => self::t($e ? 'essay_button' : 'welcome_button', $lang),
            'link' => $e ? $e->url($lang) : site_url('/journal', $lang),
            'leaveUrl' => $this->reader->unsubscribeUrl(),
            'logo' => url('images/mail/logo-mark.png'),
            // the two newest essays: a first read after the welcome, or more to read after this one
            'latest' => Essay::published()->when($e, fn ($q) => $q->whereKeyNot($e->id))->orderByDesc('date')->take(2)->get(),
            'date' => $e?->date,
        ]);
    }
}
