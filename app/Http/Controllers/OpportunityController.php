<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Opportunity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class OpportunityController extends Controller
{
    public function update(Request $request, string $current_team, Opportunity $opportunity): RedirectResponse
    {
        abort_unless($opportunity->team_id === $request->user()->current_team_id, 403);
        $data = $request->validate(['stage' => ['required', 'in:Prospección,Calificación,Propuesta,Negociación,Ganada']]);
        DB::transaction(function () use ($request, $opportunity, $data): void {
            $opportunity = Opportunity::whereKey($opportunity->id)->lockForUpdate()->firstOrFail();
            $from = $opportunity->stage;
            $to = $data['stage'];
            if ($from === $to) {
                return;
            }

            $opportunity->update($data);
            $opportunity->client?->recordHistory(
                $request->user(),
                'opportunity_stage_change',
                "Oportunidad «{$opportunity->name}»: {$from} → {$to}",
                ['opportunity_id' => $opportunity->id, 'from' => $from, 'to' => $to],
            );
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Etapa actualizada.'),
        ]);

        return back();
    }

    public function store(Request $request, string $current_team, Client $client): RedirectResponse
    {
        abort_unless($client->team_id === $request->user()->current_team_id, 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'between:0,999999999999.99'],
            'stage' => ['required', 'in:Prospección,Calificación,Propuesta,Negociación,Ganada'],
        ]);
        DB::transaction(function () use ($request, $client, $data): void {
            $opportunity = new Opportunity($data);
            $opportunity->client()->associate($client);
            $opportunity->company = $client->company ?? $client->name;
            $opportunity->team_id = $client->team_id;
            $opportunity->save();

            $client->recordHistory(
                $request->user(),
                'opportunity_created',
                "Oportunidad creada: «{$opportunity->name}» · {$opportunity->stage}",
                ['opportunity_id' => $opportunity->id, 'stage' => $opportunity->stage, 'amount' => $opportunity->amount],
            );
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Oportunidad creada.'),
        ]);

        return back();
    }
}
