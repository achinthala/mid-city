<?php

namespace modules\customapi\services;

use yii\base\Component;
use craft\elements\Entry;

class LocationsService extends Component
{
    // Public Methods
    // =========================================================================

    public function filterLocations($params): array
    {

        $target = $params['near'] ?? null;
        $range = $params['range'] ?? 50;

        // Find Elements
        $entries = Entry::find()->section('stores');

        if ($target) {
            $entries = $entries
                ->address([
                    'target' => $target,
                    'range' => $range
                ])
                ->orderBy('distance');
        }
        
        return array_values($entries->all());
    }

    public function locationsResource($locations): array
    {
        return array_map(function ($store) {            
            $manager = $store->manager->one();
            $storeDetails = $store->storeDetails->one();

            return [
                'id' => $store->id,
                'title' => $store->title,
                'location' => [
                    'lat' => $store->address->lat,
                    'lng' => $store->address->lng,
                ],
                'address' => $store->address->multiline(1),
                'phone' => $storeDetails?->phone,
                'hours' => $storeDetails?->hours,
                'showroom_hours' => $storeDetails?->showroomHours,
                'distance' => $store->address->distance ?? null,
                'manager' => $manager ? [
                    'name' => $manager->fullName,
                    'email' => $manager->email,
                    'phone' => $manager->phone,
                ] : null
            ];
        }, $locations);
    }
}
