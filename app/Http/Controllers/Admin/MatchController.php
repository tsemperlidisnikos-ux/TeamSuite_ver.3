<?php

namespace App\Http\Controllers\Admin;

use App\Models\AcademyClass;
use App\Models\Facility;
use App\Models\Sport;
use App\Models\SportMatch;
use Illuminate\Http\Request;
use Inertia\Response;

class MatchController extends ClubResourceController
{
    protected function resourceKey(): string
    {
        return 'matches';
    }

    public function index(Request $request): Response
    {
        $this->repairLegacyMatches($request);

        $clubId = $this->clubId($request);
        $classes = AcademyClass::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->orderBy('name')
            ->get(['id', 'name']);
        $facilities = Facility::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->orderBy('name')
            ->get(['id', 'name']);
        $sports = Sport::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->orderBy('name')
            ->pluck('name')
            ->values()
            ->all();

        $fields = array_map(function (array $field) use ($classes, $facilities, $sports) {
            if ($field['name'] === 'academy_class_id') {
                $field['options'] = $classes->map(fn (AcademyClass $c) => [
                    'value' => (string) $c->id,
                    'label' => $c->name,
                ])->values()->all();
            }
            if ($field['name'] === 'venue') {
                $field['type'] = 'select';
                $field['options'] = $facilities->map(fn (Facility $f) => [
                    'value' => $f->name,
                    'label' => $f->name,
                ])->values()->all();
            }
            if ($field['name'] === 'sport') {
                $field['options'] = collect($sports)->map(fn (string $name) => [
                    'value' => $name,
                    'label' => $name,
                ])->values()->all();
            }

            return $field;
        }, $this->config()['fields']);

        return parent::index($request)->with([
            'fields' => $fields,
            'sports' => $sports,
        ]);
    }

    private function repairLegacyMatches(Request $request): void
    {
        $this->clubQuery(SportMatch::class, $request)
            ->orderBy('id')
            ->each(function (SportMatch $match) {
                $match->normalizeLegacyImport();
            });
    }
}
