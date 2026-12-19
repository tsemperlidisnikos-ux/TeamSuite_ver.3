<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\AthleteDocument;
use App\Models\Club;
use App\Models\ParentAthleteLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ParentAthleteDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_uploads_health_card_for_linked_athlete(): void
    {
        Storage::fake('public');
        ['parent' => $parent, 'athlete' => $athlete, 'club' => $club] = $this->seedFamily();

        $this->actingAs($parent)
            ->post(route('portal.parent.documents.store'), [
                'athlete_id' => $athlete->id,
                'kind' => 'health_card',
                'expires_on' => '2027-06-30',
                'file' => UploadedFile::fake()->image('karta.jpg'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $document = AthleteDocument::query()->withoutGlobalScopes()->first();
        $this->assertNotNull($document);
        $this->assertSame($club->id, $document->club_id);
        $this->assertSame($athlete->id, $document->athlete_id);
        $this->assertSame(AthleteDocument::STATUS_PENDING, $document->status);
        $this->assertSame('2027-06-30', optional($document->expires_on)->format('Y-m-d'));
        Storage::disk('public')->assertExists($document->path);
        $this->assertFalse((bool) $athlete->fresh()->health_card);
    }

    public function test_parent_cannot_upload_for_unlinked_athlete(): void
    {
        Storage::fake('public');
        ['parent' => $parent, 'club' => $club] = $this->seedFamily();
        $other = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Άλλος',
            'last_name' => 'Αθλητής',
            'status' => 'active',
        ]);

        $this->actingAs($parent)
            ->from(route('portal.parent', ['tab' => 'documents']))
            ->post(route('portal.parent.documents.store'), [
                'athlete_id' => $other->id,
                'kind' => 'photo',
                'file' => UploadedFile::fake()->image('photo.jpg'),
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('athlete_id');

        $this->assertSame(0, AthleteDocument::query()->withoutGlobalScopes()->count());
    }

    public function test_secretariat_approval_updates_health_card(): void
    {
        Storage::fake('public');
        ['parent' => $parent, 'athlete' => $athlete, 'club' => $club] = $this->seedFamily();
        $staff = $this->clubUser($club, 'secretariat');

        $this->actingAs($parent)->post(route('portal.parent.documents.store'), [
            'athlete_id' => $athlete->id,
            'kind' => 'health_card',
            'expires_on' => '2027-06-30',
            'file' => UploadedFile::fake()->image('karta.jpg'),
        ]);

        $document = AthleteDocument::query()->withoutGlobalScopes()->firstOrFail();

        $this->actingAs($staff)
            ->post(route('admin.athlete-documents.review', $document->id), [
                'status' => 'approved',
                'expires_on' => '2027-06-30',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Το έγγραφο εγκρίθηκε.');

        $athlete->refresh();
        $this->assertTrue((bool) $athlete->health_card);
        $this->assertSame('2027-06-30', optional($athlete->health_card_expires)->format('Y-m-d'));
        $this->assertSame(AthleteDocument::STATUS_APPROVED, $document->fresh()->status);
    }

    public function test_coach_cannot_review_documents(): void
    {
        Storage::fake('public');
        ['club' => $club] = $this->seedFamily();
        $coach = $this->clubUser($club, 'coach');

        $this->actingAs($coach)
            ->get(route('admin.athlete-documents.index'))
            ->assertForbidden();
    }

    public function test_parent_cannot_download_another_family_document(): void
    {
        Storage::fake('public');
        ['parent' => $parent, 'athlete' => $athlete, 'club' => $club] = $this->seedFamily();

        $this->actingAs($parent)->post(route('portal.parent.documents.store'), [
            'athlete_id' => $athlete->id,
            'kind' => 'consent',
            'file' => UploadedFile::fake()->image('consent.jpg'),
        ]);
        $document = AthleteDocument::query()->withoutGlobalScopes()->firstOrFail();

        $stranger = $this->clubUser($club, 'parent');

        $this->actingAs($stranger)
            ->get(route('athlete-documents.file', $document->id))
            ->assertNotFound();
    }

    public function test_health_card_upload_requires_expiry_date(): void
    {
        Storage::fake('public');
        ['parent' => $parent, 'athlete' => $athlete] = $this->seedFamily();

        $this->actingAs($parent)
            ->from(route('portal.parent'))
            ->post(route('portal.parent.documents.store'), [
                'athlete_id' => $athlete->id,
                'kind' => 'health_card',
                'file' => UploadedFile::fake()->image('karta.jpg'),
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('expires_on');
    }

    /**
     * @return array{club: Club, parent: User, athlete: Athlete}
     */
    private function seedFamily(): array
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Docs Club',
            'slug' => 'docs-'.Str::random(6),
            'is_active' => true,
        ]);

        $parent = $this->clubUser($club, 'parent');
        $athlete = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Μαρία',
            'last_name' => 'Παπα',
            'status' => 'active',
            'health_card' => false,
            'gdpr_consent' => 'pending',
        ]);

        ParentAthleteLink::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'parent_user_id' => $parent->id,
            'athlete_id' => $athlete->id,
            'relation' => 'parent',
        ]);

        return ['club' => $club, 'parent' => $parent, 'athlete' => $athlete];
    }

    private function clubUser(Club $club, string $role): User
    {
        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, ['role' => $role, 'is_active' => true]);

        return $user;
    }
}
