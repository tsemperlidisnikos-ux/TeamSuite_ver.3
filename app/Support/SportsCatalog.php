<?php

namespace App\Support;

class SportsCatalog
{
    /**
     * @return list<array{id: string, label: string, sports: list<array{name: string, aliases: list<string>}>}>
     */
    public static function categories(): array
    {
        return [
            self::category('team', 'Team', [
                ['Beach Volley'], ['Boccia'], ['Bowls'], ['Croquet'], ['Futsal'], ['Gaelic Football'],
                ['Lacrosse'], ['Shinty'], ['Soccer'],
                ['Αμερικανικό Ποδόσφαιρο', 'American Football'],
                ['Βόλεϊ', 'Volleyball', 'VOLLEYBALL', 'Βόλεϊμπολ', 'Βόλλευ', 'Βόλεϋ'],
                ['Γυναικείο Ποδόσφαιρο', "Women's Football"],
                ['Κρίκετ', 'Cricket'],
                ['Μπάσκετ', 'Basketball', 'BASKETBALL', 'Basket'],
                ['Μπέιζμπολ', 'Baseball'],
                ['Ποδόσφαιρο', 'Football', 'Soccer Football'],
                ['Ράγκμπι', 'Rugby'],
                ['Χάντμπολ', 'Handball'],
                ['Χόκεϊ', 'Hockey', 'Field Hockey'],
            ]),
            self::category('individual', 'Individual', [
                ['Polo'], ['Αεραθλητισμός', 'Air sports'], ['Αναρρίχηση', 'Climbing'],
                ['Ιππασία', 'Equestrian'], ['Μηχανοκίνητος Αθλητισμός', 'Motor sports'],
                ['Μοντέρνο Πένταθλο', 'Modern Pentathlon'], ['Ορεινή Πεζοπορία', 'Mountain Hiking', 'Hiking'],
                ['Ορεινή Ποδηλασία', 'Mountain Biking', 'MTB'], ['Πένταθλο', 'Pentathlon'],
                ['Ποδηλασία', 'Cycling'], ['Ρόλερς', 'Rollers', 'Roller Skating'],
                ['Σκέιτ', 'Skate', 'Skateboarding'], ['Σκοποβολή', 'Shooting'],
                ['Στίβος', 'Athletics', 'Track and Field'], ['Τοξοβολία', 'Archery'], ['Τρίαθλο', 'Triathlon'],
            ]),
            self::category('water', 'Water sports', [
                ['Aqua Fitness'], ['Baby Swimming'], ['Stand Up Paddle', 'SUP'], ['Underwater Hockey'],
                ['Ιστιοπλοΐα', 'Sailing'], ['Ιστιοπλοΐα Ανοικτής Θαλάσσης', 'Offshore Sailing'],
                ['Καγιάκ', 'Kayak', 'Kayaking'], ['Καλλιτεχνική Κολύμβηση', 'Artistic Swimming'],
                ['Καταδύσεις', 'Diving'], ['Κολύμβηση', 'Swimming'], ['Κωπηλασία', 'Rowing'],
                ['Συγχρονισμένη Κολύμβηση', 'Synchronized Swimming'], ['Υδατοσφαίριση', 'Water Polo'],
            ]),
            self::category('martial', 'Martial arts', [
                ['Aikido'], ['Brazilian Jiu Jitsu', 'BJJ'], ['Extreme Martial Arts'], ['Grappling'],
                ['Haedong Kumdo'], ['Jiu Jitsu'], ['Kendo'], ['Kick Boxing', 'Kickboxing'],
                ['Krav Maga'], ['Kung Fu'], ['MMA'], ['Muay Thai'], ['Okinawa te tai'],
                ['Point Fighting'], ['Soo Bahk Do'], ['Striking MMA'], ['Tae Kwon Do', 'Taekwondo'],
                ['Tang Soo Do'], ['Wushu Sanda'], ['Αυτοάμυνα', 'Self-defense', 'Self defence'],
                ['Καράτε', 'Karate'], ['Ξιφασκία', 'Fencing'], ['Παγκράτιο', 'Pankration'],
                ['Πάλη', 'Wrestling'], ['Πυγμαχία', 'Boxing'], ['Τζούντο', 'Judo'],
            ]),
            self::category('racket', 'Racket sports', [
                ['Badminton'], ['Padel'], ['Πινγκ Πονγκ', 'Ping Pong', 'Table Tennis'],
                ['Τένις', 'Tennis'], ['Τοιχοσφαίριση', 'Squash'],
            ]),
            self::category('dance', 'Dance & Performing arts', [
                ['Aerial Arts'], ['Break Dance', 'Breakdance'], ['Cheerleading'], ['Highland Dancing'],
                ['Hip Hop'], ['Latin'], ['Musical Theater', 'Musical Theatre'],
                ['Ακροβατικά πανιά', 'Aerial silks'], ['Αργεντίνικο Tango', 'Argentine Tango'],
                ['Θέατρο', 'Theater', 'Theatre'], ['Κλασσικό Μπαλέτο', 'Classical Ballet', 'Ballet'],
                ['Μοντέρνος Χορός', 'Modern Dance'], ['Μουσικοκινητική Αγωγή'],
                ['Σύγχρονος Χορός', 'Contemporary Dance'], ['Τραγούδι', 'Singing'],
                ['Τσιρλίντινγκ', 'ΤΣΙΡΛΙΝΤΙΝΓΚ'], ['Χορός', 'Dance'],
            ]),
            self::category('gym', 'Gymnastics & Fitness', [
                ['Babygym'], ['Cross Training', 'CrossFit'], ['Kangoo'], ['Parkour'],
                ['Personal Training'], ['Pilates'], ['Tai Chi'], ['Yoga'],
                ['Άρση Βαρών', 'Weightlifting'], ['Αεροβική γυμναστική', 'Aerobics'],
                ['Αισθητική Ομαδική Γυμναστική'], ['Ακροβατική γυμναστική', 'Acrobatic gymnastics'],
                ['Αποκατάσταση ΑΜΕΑ'], ['Γυμναστική', 'Gymnastics'],
                ['Ενόργανη Γυμναστική', 'Artistic gymnastics'], ['Ενδυνάμωση', 'Strengthening'],
                ['Καλλισθενική γυμναστική', 'Calisthenics'], ['Ρυθμική Γυμναστική', 'Rhythmic Gymnastics'],
                ['Τραμπολίνο', 'Trampoline'],
            ]),
            self::category('winter', 'Winter sports', [
                ['Curling'], ['Snowboarding'], ['Χιονοδρομία', 'Skiing'], ['Χόκεϊ επί Πάγου', 'Ice Hockey'],
            ]),
            self::category('other', 'Other', [
                ['Camp'], ['E-Sports', 'Esports', 'eSports'],
                ['Ακαδημίες Κορίτσια', "Girls' Academies"], ['Ανδρικό'],
                ['Δραστηριότητες', 'Activities'], ['Σκάκι', 'Chess'],
            ]),
        ];
    }

    public static function resolveName(string $raw): ?string
    {
        $key = self::normalize($raw);
        if ($key === '') {
            return null;
        }

        foreach (self::categories() as $category) {
            foreach ($category['sports'] as $sport) {
                $candidates = array_merge([$sport['name']], $sport['aliases']);
                foreach ($candidates as $candidate) {
                    if (self::normalize($candidate) === $key) {
                        return $sport['name'];
                    }
                }
            }
        }

        return null;
    }

    public static function categoryFor(string $name): string
    {
        $resolved = self::resolveName($name) ?? $name;
        foreach (self::categories() as $category) {
            foreach ($category['sports'] as $sport) {
                if ($sport['name'] === $resolved) {
                    return $category['id'];
                }
            }
        }

        return 'other';
    }

    /**
     * @param  list<list<string>>  $sports
     * @return array{id: string, label: string, sports: list<array{name: string, aliases: list<string>}>}
     */
    private static function category(string $id, string $label, array $sports): array
    {
        return [
            'id' => $id,
            'label' => $label,
            'sports' => array_map(function (array $sport) {
                $name = array_shift($sport);

                return [
                    'name' => $name,
                    'aliases' => array_values($sport),
                ];
            }, $sports),
        ];
    }

    private static function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return $value;
    }
}
