<?php

namespace App\Domains\Search;

use App\Domains\Blog\Post;
use App\Domains\Bookings\Booking;
use App\Domains\Cms\Faq;
use App\Domains\Guides\Guide;
use App\Domains\Identity\Permission;
use App\Domains\Identity\User;
use App\Domains\Pages\Page;
use App\Domains\Persons\Person;
use App\Domains\Persons\PersonDirectory;
use App\Domains\Trips\Trip;
use App\Domains\Trips\TripDirectory;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Search domain: the registry of sources (one per request) and the built-in sources. Search is a read-only view over
 * the domains, so these sources read the models of those domains directly, only the readable columns (never sealed
 * blocks); a domain with its own rules (messages, payments) registers its source itself.
 */
class SearchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SearchSources::class);
    }

    public function boot(): void
    {
        $this->callAfterResolving(SearchSources::class, fn (SearchSources $sources) => $sources
            ->add('aanmeldingen', 'Aanmeldingen', Permission::Bookings, true, $this->bookings(...))
            ->add('deelnemers', 'Deelnemers', Permission::Participants, true, $this->persons(...))
            ->add('reizen', 'Reizen', Permission::Trips, false, $this->trips(...))
            ->add('reisleiders', 'Reisleiders', Permission::Trips, false, $this->guides(...))
            ->add('paginas', "Pagina's", Permission::Content, false, $this->pages(...))
            ->add('blog', 'Blog', Permission::Content, false, $this->posts(...))
            ->add('faq', 'Veelgestelde vragen', Permission::Content, false, $this->faqs(...))
            ->add('gebruikers', 'Gebruikers', Permission::Users, false, $this->users(...)));
        RateLimiter::for('search', function (Request $request): Limit {
            $id = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(60)->by(is_string($id) ? $id : (string) $request->ip());
        });
    }

    /**
     * @param  list<string>  $words
     * @return list<SearchHit>
     */
    private function bookings(array $words, int $limit): array
    {
        $query = Booking::query();
        $query->where(function ($where) use ($words): void {
            app(PersonDirectory::class)->whereMatches($where, 'person_id', implode(' ', $words));
            // References are stored in capitals (unique index).
            $where->orWhereIn('reference', array_map(mb_strtoupper(...), $words));
        });
        $bookings = $query->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get(['id', 'reference', 'person_id', 'trip_id']);
        $persons = app(PersonDirectory::class)->summariesFor(array_values(array_map(fn (Booking $booking): string => $booking->person_id, $bookings->all())));
        $trips = app(TripDirectory::class)->summariesFor(array_values(array_map(fn (Booking $booking): string => $booking->trip_id, $bookings->all())));

        return array_values($bookings->map(function (Booking $booking) use ($persons, $trips): SearchHit {
            $trip = $trips[$booking->trip_id] ?? null;

            return new SearchHit($booking->id, $booking->reference.' · '.($persons[$booking->person_id]['name'] ?? ''),
                $trip === null ? '' : $trip['title'].', '.$this->date($trip['departure_date']), '/app/aanmeldingen/'.$booking->id);
        })->all());
    }

    /**
     * @param  list<string>  $words
     * @return list<SearchHit>
     */
    private function persons(array $words, int $limit): array
    {
        $query = SearchLike::everyWord(Person::query()->whereNull('anonymized_at'),
            "last_name || ' ' || first_names || ' ' || call_name || ' ' || email || ' ' || mobile || ' ' || city", $words);

        return array_values($query->orderByRaw('lower(last_name), lower(first_names), id')->limit($limit)
            ->get(['id', 'first_names', 'call_name', 'last_name', 'email', 'city'])
            ->map(fn (Person $person): SearchHit => new SearchHit($person->id, $person->last_name.', '.($person->call_name !== '' ? $person->call_name : $person->first_names),
                implode(' · ', array_filter([$person->email, $person->city])), '/app/deelnemers/'.$person->id))->all());
    }

    /**
     * @param  list<string>  $words
     * @return list<SearchHit>
     */
    private function trips(array $words, int $limit): array
    {
        $query = SearchLike::everyWord(Trip::query(), "title || ' ' || coalesce(trip_code, '') || ' ' || slug", $words);

        return array_values($query->orderByRaw('departure_date DESC NULLS LAST, id DESC')->limit($limit)
            ->get(['id', 'title', 'trip_code', 'departure_date', 'published'])
            ->map(fn (Trip $trip): SearchHit => new SearchHit($trip->id, $trip->title.($trip->trip_code !== null && $trip->trip_code !== '' ? ' ('.$trip->trip_code.')' : ''),
                implode(' · ', array_filter([$this->date($trip->departure_date->format('Y-m-d')), $trip->published ? '' : 'concept'])), '/app/reizen/'.$trip->id))->all());
    }

    /**
     * @param  list<string>  $words
     * @return list<SearchHit>
     */
    private function guides(array $words, int $limit): array
    {
        return array_values(SearchLike::everyWord(Guide::query(), "name || ' ' || surname || ' ' || slug", $words)->orderByRaw('lower(name), lower(surname), id')
            ->limit($limit)->get(['id', 'name', 'surname'])
            ->map(fn (Guide $guide): SearchHit => new SearchHit($guide->id, trim($guide->name.' '.$guide->surname), '', '/app/reisleiders/'.$guide->id))->all());
    }

    /**
     * @param  list<string>  $words
     * @return list<SearchHit>
     */
    private function pages(array $words, int $limit): array
    {
        return array_values(SearchLike::everyWord(Page::query(), "title || ' ' || path", $words)->orderByRaw('lower(title), id')
            ->limit($limit)->get(['id', 'title', 'path'])
            ->map(fn (Page $page): SearchHit => new SearchHit($page->id, $page->title, $page->path, '/app/paginas/'.$page->id))->all());
    }

    /**
     * @param  list<string>  $words
     * @return list<SearchHit>
     */
    private function posts(array $words, int $limit): array
    {
        return array_values(SearchLike::everyWord(Post::query(), "title || ' ' || slug", $words)->orderByRaw('created_at DESC, id DESC')
            ->limit($limit)->get(['id', 'title', 'slug'])
            ->map(fn (Post $post): SearchHit => new SearchHit($post->id, $post->title, '/'.$post->slug.'/', '/app/blog/'.$post->id))->all());
    }

    /**
     * @param  list<string>  $words
     * @return list<SearchHit>
     */
    private function faqs(array $words, int $limit): array
    {
        return array_values(SearchLike::everyWord(Faq::query(), 'question', $words)->orderBy('sort_order')->orderBy('id')
            ->limit($limit)->get(['id', 'question'])
            ->map(fn (Faq $faq): SearchHit => new SearchHit($faq->id, $faq->question, '', '/app/faq/'.$faq->id))->all());
    }

    /**
     * @param  list<string>  $words
     * @return list<SearchHit>
     */
    private function users(array $words, int $limit): array
    {
        return array_values(SearchLike::everyWord(User::query(), "name || ' ' || email", $words)->orderByRaw('lower(name), id')
            ->limit($limit)->get(['id', 'name', 'email'])
            ->map(fn (User $user): SearchHit => new SearchHit($user->id, $user->name, $user->email, '/app/gebruikers/'.$user->id))->all());
    }

    private function date(string $iso): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $match) === 1 ? $match[3].'-'.$match[2].'-'.$match[1] : $iso;
    }
}
