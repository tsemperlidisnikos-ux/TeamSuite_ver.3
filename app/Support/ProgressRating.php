<?php

namespace App\Support;

use App\Models\ProgressReport;

final class ProgressRating
{
    /** @return array<string, string> */
    public static function skillLabels(): array
    {
        return [
            'technique' => 'Τεχνική',
            'physical' => 'Φυσική κατάσταση',
            'tactical' => 'Τακτική',
            'attitude' => 'Συμπεριφορά',
            'effort' => 'Προσπάθεια',
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, int>
     */
    public static function normalizeSkills(array $raw): array
    {
        $out = [];
        foreach (array_keys(self::skillLabels()) as $key) {
            if (! array_key_exists($key, $raw)) {
                continue;
            }
            $value = (int) $raw[$key];
            if ($value >= 1 && $value <= 5) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, int>  $skills
     */
    public static function averageSkill(array $skills): ?float
    {
        if ($skills === []) {
            return null;
        }

        return round(array_sum($skills) / count($skills), 1);
    }

    /**
     * @return array{
     *     id: string,
     *     report_date: ?string,
     *     title: ?string,
     *     body: ?string,
     *     rating: ?int,
     *     skills: array<string, int>,
     *     skill_average: ?float,
     *     author: ?string,
     *     coach_id: ?string,
     *     athlete_id: string,
     *     visible_to_family: bool,
     *     created_at: ?string
     * }
     */
    public static function toArray(ProgressReport $report): array
    {
        $meta = is_array($report->meta) ? $report->meta : [];
        $skills = self::normalizeSkills(is_array($meta['skills'] ?? null) ? $meta['skills'] : []);
        $rating = isset($meta['rating']) ? (int) $meta['rating'] : null;
        if ($rating !== null && ($rating < 1 || $rating > 5)) {
            $rating = null;
        }

        return [
            'id' => (string) $report->id,
            'report_date' => optional($report->report_date)?->format('Y-m-d'),
            'title' => isset($meta['title']) ? (string) $meta['title'] : null,
            'body' => $report->body,
            'rating' => $rating,
            'skills' => $skills,
            'skill_average' => self::averageSkill($skills),
            'author' => isset($meta['author']) ? (string) $meta['author'] : null,
            'coach_id' => $report->coach_id ? (string) $report->coach_id : null,
            'athlete_id' => (string) $report->athlete_id,
            'visible_to_family' => array_key_exists('visible_to_family', $meta)
                ? (bool) $meta['visible_to_family']
                : true,
            'created_at' => optional($report->created_at)?->toIso8601String(),
        ];
    }
}
