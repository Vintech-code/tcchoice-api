<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\RoleSlug;
use App\Models\User;
use App\Services\Recommendation\TccProgrammeCatalogueRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgrammePublishingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_programme_guidance_save_requires_source_and_keeps_protected_facts(): void
    {
        $this->actingAs($this->admin());
        $url = '/api/v1/admin/programmes/bs-information-technology/media';
        $this->putJson($url, ['description' => 'Updated description'])->assertUnprocessable();
        $this->putJson($url, ['description' => 'Updated description', 'learning_areas' => ['Computing'], 'career_directions' => ['Developer'], 'source' => 'TCC curriculum', 'display_name' => 'Invalid name'])->assertOk();
        $programme = collect($this->app->make(TccProgrammeCatalogueRepository::class)->current()['programmes'])->firstWhere('id', 'bs-information-technology');
        $this->assertSame('Updated description', $programme['description']);
        $this->assertSame(['Computing'], $programme['learning_areas']);
        $this->assertSame(['Developer'], $programme['career_directions']);
        $this->assertSame('TCC curriculum', $programme['admin_guidance']['source']);
        $this->assertSame('BS Information Technology', $programme['display_name']);
    }

    public function test_saving_programme_media_does_not_publish_shared_draft(): void
    {
        $admin = $this->admin();
        $draft = $this->actingAs($admin)->postJson('/api/v1/admin/configurations/catalogue')->assertCreated()->json('data');
        $draft['payload']['programmes'][1]['cover_image_url'] = '/storage/programme-media/other/cover/pending.jpg';
        $this->putJson("/api/v1/admin/configurations/versions/{$draft['id']}", ['payload' => $draft['payload']])->assertOk();
        $this->putJson('/api/v1/admin/programmes/bs-information-technology/media', ['cover_image_url' => '/storage/programme-media/bs-information-technology/cover/new.jpg'])->assertOk();
        $current = collect($this->app->make(TccProgrammeCatalogueRepository::class)->current()['programmes'])->keyBy('id');
        $this->assertSame('/storage/programme-media/bs-information-technology/cover/new.jpg', $current['bs-information-technology']['cover_image_url']);
        $this->assertNotSame('/storage/programme-media/other/cover/pending.jpg', $current[$draft['payload']['programmes'][1]['id']]['cover_image_url'] ?? null);
        $this->assertDatabaseHas('configuration_versions', ['id' => $draft['id'], 'status' => 'draft']);
        $this->putJson('/api/v1/admin/programmes/bs-information-technology/media', ['cover_image_url' => '/storage/programme-media/other/cover/x.jpg'])->assertUnprocessable();
    }

    public function test_admin_previews_exact_catalogue_changes_before_publishing(): void
    {
        $admin = $this->admin();
        $draft = $this->actingAs($admin)->postJson('/api/v1/admin/configurations/catalogue')
            ->assertCreated()->json('data');
        $draft['payload']['programmes'][0]['display_name'] = 'Unsupported renamed programme';
        $draft['payload']['programmes'][0]['description'] = 'Unsupported replacement description.';
        $draft['payload']['programmes'][0]['riasec_profile'] = ['A', 'S', 'E'];
        $draft['payload']['programmes'][0]['recommended_strands'] = ['STEM'];
        $draft['payload']['programmes'][0]['strand_guidance'] = 'Removed guidance.';
        $draft['payload']['programmes'][0]['cover_image_position'] = ['x' => 65, 'y' => 40, 'zoom' => 1.3];
        $draft['payload']['programmes'][0]['duration'] = ['display' => '99 years'];
        $draft['payload']['programmes'][0]['eligibility_group'] = 'board';

        $this->actingAs($admin)->postJson("/api/v1/admin/configurations/versions/{$draft['id']}/preview", [
            'payload' => $draft['payload'],
        ])->assertOk()
            ->assertJsonPath('data.hasChanges', true)
            ->assertJsonPath('data.changedProgrammeCount', 1)
            ->assertJsonPath('data.programmeChanges.0.programmeId', 'bs-information-technology')
            ->assertJsonFragment(['field' => 'cover_image_position', 'after' => ['x' => 65, 'y' => 40, 'zoom' => 1.3]])
            ->assertJsonMissing(['field' => 'display_name', 'after' => 'Unsupported renamed programme'])
            ->assertJsonMissing(['field' => 'description', 'after' => 'Unsupported replacement description.'])
            ->assertJsonMissing(['field' => 'riasec_profile', 'after' => ['A', 'S', 'E']])
            ->assertJsonMissing(['field' => 'recommended_strands'])
            ->assertJsonMissing(['field' => 'strand_guidance'])
            ->assertJsonMissing(['field' => 'duration', 'after' => ['display' => '99 years']])
            ->assertJsonMissing(['field' => 'eligibility_group', 'after' => 'board']);
    }

    public function test_catalogue_rejects_invalid_media_framing_values(): void
    {
        $admin = $this->admin();
        $draft = $this->actingAs($admin)->postJson('/api/v1/admin/configurations/catalogue')
            ->assertCreated()->json('data');
        $draft['payload']['programmes'][0]['cover_image_position'] = ['x' => 120, 'y' => 50, 'zoom' => 4];

        $this->actingAs($admin)->putJson("/api/v1/admin/configurations/versions/{$draft['id']}", [
            'payload' => $draft['payload'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('payload.programmes.cover_image_position');
    }

    public function test_catalogue_rejects_changed_programme_identifiers(): void
    {
        $admin = $this->admin();
        $draft = $this->actingAs($admin)->postJson('/api/v1/admin/configurations/catalogue')
            ->assertCreated()->json('data');
        $draft['payload']['programmes'][0]['id'] = 'replacement-programme';

        $this->actingAs($admin)->putJson("/api/v1/admin/configurations/versions/{$draft['id']}", [
            'payload' => $draft['payload'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('payload.programmes');
    }

    public function test_published_catalogue_applies_only_editable_enrichment_fields(): void
    {
        $admin = $this->admin();
        $draft = $this->actingAs($admin)->postJson('/api/v1/admin/configurations/catalogue')
            ->assertCreated()->json('data');
        $draft['payload']['programmes'][0]['display_name'] = 'Unsupported renamed programme';
        $draft['payload']['programmes'][0]['description'] = 'Unsupported replacement description.';
        $draft['payload']['programmes'][0]['cover_image_position'] = ['x' => 65, 'y' => 40, 'zoom' => 1.3];

        $this->actingAs($admin)->putJson("/api/v1/admin/configurations/versions/{$draft['id']}", [
            'payload' => $draft['payload'],
        ])->assertOk();
        $this->postJson("/api/v1/admin/configurations/versions/{$draft['id']}/publish")->assertOk();

        $programmes = collect($this->app->make(TccProgrammeCatalogueRepository::class)->current()['programmes'])->keyBy('id');
        $programme = $programmes['bs-information-technology'];

        $this->assertSame('BS Information Technology', $programme['display_name']);
        $this->assertStringStartsWith('Studies hardware and software technologies', $programme['description']);
        $this->assertSame(['x' => 65, 'y' => 40, 'zoom' => 1.3], $programme['cover_image_position']);
    }

    private function admin(): User
    {
        $role = Role::query()->updateOrCreate(['slug' => RoleSlug::Admin->value], ['name' => RoleSlug::Admin->name]);
        $admin = User::factory()->create();
        $admin->roles()->attach($role);

        return $admin->load('roles');
    }
}
