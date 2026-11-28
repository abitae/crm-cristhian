<?php

namespace Tests\Feature;

use App\Enums\TeamRole;
use App\Models\Client;
use App\Models\ClientHistory;
use App\Models\ClientOption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_client_records_history_and_notes_can_be_saved(): void
    {
        $user = User::factory()->create();
        $team = $user->currentTeam;

        $this->actingAs($user)
            ->post(route('clients.store', $team->slug), [
                'name' => 'Lucía Herrera',
                'company' => 'Studio Norte',
                'tags' => [],
                'status' => null,
            ])
            ->assertSessionHasNoErrors();

        $client = Client::query()->sole();

        $this->assertDatabaseHas('client_histories', [
            'client_id' => $client->id,
            'user_id' => $user->id,
            'type' => 'created',
        ]);

        $this->postJson(route('clients.histories.store', [$team->slug, $client]), [
            'body' => 'Llamada de seguimiento agendada para el viernes.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'note')
            ->assertJsonPath('data.body', 'Llamada de seguimiento agendada para el viernes.')
            ->assertJsonPath('data.user.name', $user->name);

        $this->getJson(route('clients.histories.index', [$team->slug, $client]))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.type', 'note')
            ->assertJsonPath('data.1.type', 'created');
    }

    public function test_status_changes_are_recorded_in_client_history(): void
    {
        $user = User::factory()->create();
        $team = $user->currentTeam;

        $this->actingAs($user)
            ->post(route('client-options.store', $team->slug), ['kind' => 'status', 'name' => 'Activo']);
        $this->post(route('client-options.store', $team->slug), ['kind' => 'status', 'name' => 'En seguimiento']);

        $activo = ClientOption::where('name', 'Activo')->sole();
        $seguimiento = ClientOption::where('name', 'En seguimiento')->sole();

        $this->post(route('clients.store', $team->slug), [
            'name' => 'Cliente',
            'tags' => [],
            'status' => $activo->id,
        ])->assertSessionHasNoErrors();

        $client = Client::query()->sole();

        $this->patch(route('clients.status', [$team->slug, $client]), [
            'status' => $seguimiento->id,
        ])->assertSessionHasNoErrors();

        $this->assertTrue(
            ClientHistory::query()
                ->where('client_id', $client->id)
                ->where('type', 'status_change')
                ->where('body', 'Estado actualizado: Activo → En seguimiento')
                ->exists()
        );
    }

    public function test_history_is_scoped_to_the_client_team(): void
    {
        $owner = User::factory()->create();
        $team = $owner->currentTeam;
        $member = User::factory()->create();
        $team->members()->attach($member, ['role' => TeamRole::Member->value]);

        $this->actingAs($owner)
            ->post(route('clients.store', $team->slug), ['name' => 'Cliente', 'tags' => []]);
        $client = Client::query()->sole();

        $outsider = User::factory()->create();

        $this->actingAs($outsider)
            ->getJson(route('clients.histories.index', [$outsider->currentTeam->slug, $client]))
            ->assertForbidden();

        $this->postJson(route('clients.histories.store', [$outsider->currentTeam->slug, $client]), [
            'body' => 'No debería guardarse',
        ])->assertForbidden();

        $this->actingAs($member)
            ->postJson(route('clients.histories.store', [$team->slug, $client]), [
                'body' => 'Nota del equipo',
            ])
            ->assertCreated();
    }

    public function test_client_details_and_tags_are_recorded_only_when_they_change(): void
    {
        $user = User::factory()->create();
        $team = $user->currentTeam->slug;

        $this->actingAs($user)->post(route('client-options.store', $team), ['kind' => 'tag', 'name' => 'Prioritario']);
        $tag = ClientOption::query()->sole();
        $this->post(route('clients.store', $team), ['name' => 'Cliente', 'phone' => '555 1234', 'tags' => []])->assertSessionHasNoErrors();
        $client = Client::query()->sole();
        $url = route('clients.update', [$team, $client]);
        $data = ['name' => 'Cliente', 'phone' => '555 9876', 'tags' => [(string) $tag->id]];

        $this->put($url, $data)->assertSessionHasNoErrors();
        $this->put($url, $data)->assertSessionHasNoErrors();
        $this->put($url, [...$data, 'tags' => []])->assertSessionHasNoErrors();

        $this->getJson(route('clients.histories.index', [$team, $client]))
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.meta.removed.0', 'Prioritario')
            ->assertJsonPath('data.1.meta.added.0', 'Prioritario')
            ->assertJsonPath('data.2.meta.changes.phone.from', '555 1234')
            ->assertJsonPath('data.2.meta.changes.phone.to', '555 9876')
            ->assertJsonPath('data.2.user.id', $user->id);
    }

    public function test_older_history_can_be_loaded_after_a_new_entry_is_added(): void
    {
        $user = User::factory()->create();
        $team = $user->currentTeam->slug;
        $this->actingAs($user)->post(route('clients.store', $team), ['name' => 'Cliente', 'tags' => []])->assertSessionHasNoErrors();
        $client = Client::query()->sole();
        for ($i = 1; $i <= 50; $i++) {
            $client->recordHistory($user, 'note', "Nota {$i}");
        }

        $url = route('clients.histories.index', [$team, $client]);
        $page = $this->getJson($url)->assertJsonCount(50, 'data');
        $client->recordHistory($user, 'note', 'Nota nueva');

        $this->getJson($url.'?before='.$page->json('next_before'))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'created')
            ->assertJsonPath('next_before', null);
    }
}
