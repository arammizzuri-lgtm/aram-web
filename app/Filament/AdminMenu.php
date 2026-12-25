<?php

namespace App\Filament;

use App\Filament\Auth\Account;
use App\Filament\Pages\Backups;
use App\Filament\Pages\CostEstimator;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\EnquiryAlerts;
use App\Filament\Pages\ManageSiteContent;
use App\Filament\Pages\PhotoRooms;
use App\Filament\Pages\ProjectGrid;
use App\Filament\Pages\ReadAloudSettings;
use App\Filament\Pages\Tasks;
use App\Filament\Pages\TranslationSettings;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\ClientRooms\ClientRoomResource;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\ContactMessages\ContactMessageResource;
use App\Filament\Resources\Drawings\DrawingResource;
use App\Filament\Resources\Essays\EssayResource;
use App\Filament\Resources\Greetings\GreetingResource;
use App\Filament\Resources\JobApplications\JobApplicationResource;
use App\Filament\Resources\JobOpenings\JobOpeningResource;
use App\Filament\Resources\Landmarks\LandmarkResource;
use App\Filament\Resources\MissingPages\MissingPageResource;
use App\Filament\Resources\Partners\PartnerResource;
use App\Filament\Resources\Presentations\PresentationResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\ReviewRequests\ReviewRequestResource;
use App\Filament\Resources\Statuses\StatusResource;
use App\Filament\Resources\Subscribers\SubscriberResource;
use App\Filament\Resources\Testimonials\TestimonialResource;
use App\Filament\Resources\VisitRequests\VisitRequestResource;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Pages\ListRecords;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Support\Icons\Heroicon;

use function Filament\Support\original_request;

/**
 * The admin's one map. The sidebar, the tabs across a section, the phone's bar,
 * the search's "Go to" and the New list are all read from here. A page keeps
 * its own address and badge; this only gives it its place.
 */
final class AdminMenu
{
    /**
     * group => place => [icon, page => its tab]. A place opens on its first page;
     * one with several shows them as tabs under its name.
     *
     * @return array<string, array<string, array{0: Heroicon, 1: array<class-string, string>}>>
     */
    public static function groups(): array
    {
        return [
            '' => [
                'Home' => [Heroicon::OutlinedHome, [Dashboard::class => 'Home']],
                'Tasks' => [Heroicon::OutlinedCheckCircle, [Tasks::class => 'Tasks']],
            ],
            'Clients' => [
                'Enquiries' => [Heroicon::OutlinedInbox, [ContactMessageResource::class => 'Enquiries']],
                'Visits' => [Heroicon::OutlinedCalendarDays, [VisitRequestResource::class => 'Visits']],
                'Client rooms' => [Heroicon::OutlinedKey, [ClientRoomResource::class => 'Client rooms']],
                'Presentations' => [Heroicon::OutlinedPresentationChartBar, [PresentationResource::class => 'Presentations']],
                'Reviews' => [Heroicon::OutlinedStar, [
                    TestimonialResource::class => 'Client quotes',
                    ReviewRequestResource::class => 'Review links',
                ]],
            ],
            'Website' => [
                'Projects' => [Heroicon::OutlinedBuildingOffice2, [
                    ProjectResource::class => 'All projects',
                    ProjectGrid::class => 'Homepage grid',
                    PhotoRooms::class => 'Photos by room',
                    CategoryResource::class => 'Categories',
                    StatusResource::class => 'Statuses',
                ]],
                'Journal' => [Heroicon::OutlinedNewspaper, [
                    EssayResource::class => 'Essays',
                    DrawingResource::class => 'Drawings',
                    SubscriberResource::class => 'Readers',
                ]],
                'Heritage' => [Heroicon::OutlinedBuildingLibrary, [LandmarkResource::class => 'Heritage']],
                'Partners' => [Heroicon::OutlinedUserGroup, [
                    PartnerResource::class => 'Partners & suppliers',
                    ClientResource::class => 'Client logos',
                ]],
                'Careers' => [Heroicon::OutlinedBriefcase, [
                    JobApplicationResource::class => 'Applications',
                    JobOpeningResource::class => 'Positions',
                ]],
                'Holiday cards' => [Heroicon::OutlinedGift, [GreetingResource::class => 'Holiday cards']],
                'Site content' => [Heroicon::OutlinedPencilSquare, [ManageSiteContent::class => 'Site content']],
            ],
            ' ' => [
                'Settings' => [Heroicon::OutlinedCog6Tooth, [
                    EnquiryAlerts::class => 'E-mail alerts',
                    CostEstimator::class => 'Cost estimator',
                    TranslationSettings::class => 'Translation',
                    ReadAloudSettings::class => 'Read aloud',
                    Backups::class => 'Backups',
                    MissingPageResource::class => 'Broken links',
                    Account::class => 'My account',
                ]],
            ],
        ];
    }

    /** What people type when they look for a page, beside its own name. */
    private const WORDS = [
        Dashboard::class => 'dashboard statistics visitors page views numbers',
        Tasks::class => 'to do board timeline calendar reminders',
        ContactMessageResource::class => 'messages leads contact form inbox',
        VisitRequestResource::class => 'appointments book a visit meetings calendar',
        ClientRoomResource::class => 'portal pin progress drawings payments materials stages',
        PresentationResource::class => 'pdf boards slides branding templates',
        TestimonialResource::class => 'reviews testimonials voice portrait',
        ReviewRequestResource::class => 'ask for a review whatsapp testimonial',
        ProjectResource::class => 'portfolio buildings villas',
        ProjectGrid::class => 'project grid homepage order layout tiles',
        PhotoRooms::class => 'photographs kitchen bathroom tags',
        CategoryResource::class => 'types residential commercial filter',
        StatusResource::class => 'completed under construction concept',
        EssayResource::class => 'articles blog posts research',
        DrawingResource::class => 'tracer plans walls',
        SubscriberResource::class => 'subscribers newsletter email journal readers',
        LandmarkResource::class => 'kurdistan landmarks citadel map history',
        PartnerResource::class => 'suppliers badge applications',
        ClientResource::class => 'homepage clients logo strip',
        JobApplicationResource::class => 'cv jobs hiring applicants',
        JobOpeningResource::class => 'jobs vacancies hiring careers page',
        GreetingResource::class => 'newroz eid greeting cards',
        ManageSiteContent::class => 'texts words translations homepage footer contact google numbers services pictures',
        EnquiryAlerts::class => 'enquiry alerts mailbox smtp notifications weekly report morning',
        CostEstimator::class => 'prices rates house cost calculator',
        TranslationSettings::class => 'claude api key automatic languages',
        ReadAloudSettings::class => 'voice audio listen speech',
        Backups::class => 'database download copy restore',
        MissingPageResource::class => '404 redirects missing pages',
        Account::class => 'password name email profile sign in',
    ];

    /** @return array<NavigationGroup> */
    public static function navigation(): array
    {
        return collect(self::groups())->map(fn (array $places, string $group) => NavigationGroup::make(trim($group) ?: null)->collapsible(false)
            ->items(collect($places)->map(fn (array $place, string $label) => self::item($label, ...$place))->values()->all()))
            ->values()->all();
    }

    private static function item(string $label, Heroicon $icon, array $pages): NavigationItem
    {
        $first = array_key_first($pages);
        $badge = self::badge(array_keys($pages));

        return NavigationItem::make($label)
            ->icon($icon)
            ->url($first::getUrl())
            ->isActiveWhen(fn (): bool => original_request()->routeIs(...array_map(fn (string $page) => $page::getNavigationItemActiveRoutePattern(), array_keys($pages))))
            // one colour for "waiting for you"; the tasks turn red when one is late
            ->badge($badge ? (string) $badge : null, $first === Tasks::class ? Tasks::getNavigationBadgeColor() : 'primary')
            ->badgeTooltip($first::getNavigationBadgeTooltip());
    }

    /** What waits in a page, or in several together. */
    private static function badge(array $pages): int
    {
        return array_sum(array_map(fn (string $page) => (int) $page::getNavigationBadge(), $pages));
    }

    /** The place a page (its Livewire component) is in: [its label, its icon, its pages, which of them]. */
    private static function placeOf(object $page): ?array
    {
        $class = $page instanceof ResourcePage ? $page::getResource() : $page::class;
        foreach (self::groups() as $places) {
            foreach ($places as $label => [$icon, $pages]) {
                if (isset($pages[$class])) {
                    return [$label, $icon, $pages, $class];
                }
            }
        }

        return null;
    }

    /** The icon of a page's place, for a list with nothing in it yet. */
    public static function icon(object $page): ?Heroicon
    {
        return self::placeOf($page)[1] ?? null;
    }

    /**
     * What stands at the head of a page. A list or a page of its own: the name of
     * its place, and the place's pages as tabs when there are several. A record's
     * page: the way back to its list.
     *
     * @return array{place: ?string, tabs: list<array{label: string, url: string, on: bool, badge: int}>, back: ?array{label: string, url: string}}
     */
    public static function head(object $page): array
    {
        [$place, , $pages, $here] = self::placeOf($page) ?? [null, null, [], null];
        if ($place && $page instanceof ResourcePage && ! $page instanceof ListRecords) {
            return ['place' => null, 'tabs' => [], 'back' => ['label' => $pages[$here], 'url' => $here::getUrl()]];
        }

        return ['place' => $place, 'back' => null, 'tabs' => count($pages) < 2 ? [] : collect($pages)->map(fn (string $label, string $class) => [
            'label' => $label, 'url' => $class::getUrl(), 'on' => $class === $here, 'badge' => self::badge([$class]),
        ])->values()->all()];
    }

    /**
     * The pages whose name, place or words begin a word with each thing typed.
     *
     * @return list<array{label: string, place: string, url: string}>
     */
    public static function find(string $typed): array
    {
        $words = preg_split('/\s+/', mb_strtolower(trim($typed)), flags: PREG_SPLIT_NO_EMPTY);
        $found = [];
        foreach (self::groups() as $places) {
            foreach ($places as $place => [, $pages]) {
                foreach ($pages as $class => $label) {
                    $text = ' '.mb_strtolower("$label $place ".(self::WORDS[$class] ?? ''));
                    if ($words && collect($words)->every(fn (string $word) => str_contains($text, " $word"))) {
                        $found[] = ['label' => $label, 'place' => $place, 'url' => $class::getUrl()];
                    }
                }
            }
        }

        return $found;
    }

    /**
     * What can be started from anywhere, each in one click.
     *
     * @return list<array{label: string, icon: Heroicon, url: string}>
     */
    public static function create(): array
    {
        return [
            ['label' => 'Task', 'icon' => Heroicon::OutlinedCheckCircle, 'url' => Tasks::getUrl(['action' => 'newTask'])],
            ['label' => 'Project', 'icon' => Heroicon::OutlinedBuildingOffice2, 'url' => ProjectResource::getUrl('create')],
            ['label' => 'Client room', 'icon' => Heroicon::OutlinedKey, 'url' => ClientRoomResource::getUrl('create')],
            ['label' => 'Presentation', 'icon' => Heroicon::OutlinedPresentationChartBar, 'url' => PresentationResource::getUrl('index', ['action' => 'create'])],
            ['label' => 'Review link', 'icon' => Heroicon::OutlinedStar, 'url' => ReviewRequestResource::getUrl('index', ['action' => 'create'])],
            ['label' => 'Essay', 'icon' => Heroicon::OutlinedNewspaper, 'url' => EssayResource::getUrl('create')],
        ];
    }

    /**
     * The five places at the thumb on a phone; the fifth opens the whole menu.
     *
     * @return list<array{label: string, icon: Heroicon, url: string, on: bool, badge: int}>
     */
    public static function phoneBar(): array
    {
        return collect(self::groups())->collapse()->only(['Home', 'Tasks', 'Enquiries', 'Client rooms'])
            ->map(fn (array $place, string $label) => [
                'label' => $label === 'Client rooms' ? 'Rooms' : $label,
                'icon' => $place[0],
                'url' => ($class = array_key_first($place[1]))::getUrl(),
                'on' => original_request()->routeIs($class::getNavigationItemActiveRoutePattern()),
                'badge' => self::badge([$class]),
            ])->values()->all();
    }
}
