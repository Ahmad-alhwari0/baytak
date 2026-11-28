<?php

namespace App\Services\Search;

use App\Models\Favorite;
use App\Models\Property;
use App\Models\SavedSearch;
use App\Models\User;
use App\Services\Activity\NotificationService;

class PropertyAlertService
{
    public function __construct(private SearchService $search, private NotificationService $notices) {}

    public function published(Property $property, array $drops, string $eventKey): void
    {
        $validDrops = [];
        foreach ($drops as $period => $drop) {
            // Ignore delayed jobs if the new price is no longer current.
            $currentPrice = $property->prices()
                ->where('is_active', true)
                ->where('rental_period', $period)
                ->where('price', $drop['new'])
                ->exists();
            if ($currentPrice) {
                $validDrops[$period] = $drop;
            }
        }

        $this->notifySavedSearches($property, $validDrops, $eventKey);
        $this->notifyFavorites($property, $validDrops, $eventKey);
    }

    private function notifySavedSearches(Property $property, array $drops, string $eventKey): void
    {
        SavedSearch::where('is_active', true)
            ->where(fn ($query) => $query->where('alerts_enabled', true)->orWhere('price_drop_alert_enabled', true))
            ->chunkById(100, function ($searches) use ($property, $drops, $eventKey) {
                foreach ($searches as $saved) {
                    if (!$this->eligible($saved->user_id)) {
                        continue;
                    }
                    $match = $this->search->query($saved->filters, $saved->minimum_match_score)
                        ->whereKey($property->id)->first();
                    if (!$match) {
                        continue;
                    }
                    if ($saved->alerts_enabled) {
                        $this->notices->send(
                            $saved->user_id,
                            'saved_search_match',
                            'New matching property',
                            'A property matches your saved search.',
                            ['property_id' => $property->id, 'saved_search_id' => $saved->id, 'match_score' => (int) $match->match_score],
                            'match:'.$saved->id.':'.$property->id,
                            true,
                        );
                    }
                    if ($saved->price_drop_alert_enabled) {
                        foreach ($drops as $period => $drop) {
                            if ($saved->rental_period === null || $saved->rental_period === $period) {
                                $this->priceNotice($saved->user_id, $property->id, $period, $drop, $eventKey);
                            }
                        }
                    }
                    $saved->last_matched_at = now();
                    $saved->save();
                }
            });
    }

    private function notifyFavorites(Property $property, array $drops, string $eventKey): void
    {
        foreach ($drops as $period => $drop) {
            Favorite::where('property_id', $property->id)
                ->where('price_drop_alert_enabled', true)
                ->where('watched_rental_period', $period)
                ->chunkById(100, function ($favorites) use ($property, $period, $drop, $eventKey) {
                    foreach ($favorites as $favorite) {
                        if ($this->eligible($favorite->user_id)) {
                            $this->priceNotice($favorite->user_id, $property->id, $period, $drop, $eventKey);
                        }
                    }
                });
        }
    }

    private function eligible(int $userId): bool
    {
        return User::whereKey($userId)->activeAndVerified()->exists();
    }

    private function priceNotice(int $userId, int $propertyId, string $period, array $drop, string $eventKey): void
    {
        // Both saved searches and favorites share the same price-drop notification key.
        $this->notices->send(
            $userId,
            'price_drop',
            'Property price decreased',
            'A property you follow has a lower rental price.',
            [
                'property_id' => $propertyId,
                'rental_period' => $period,
                'old_price' => $drop['old'],
                'new_price' => $drop['new'],
            ],
            'price:'.$propertyId.':'.$period.':'.$eventKey,
            true,
        );
    }
}
