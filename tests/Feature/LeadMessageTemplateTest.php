<?php

use App\Models\Lead;
use App\Models\MessageTemplate;
use App\Models\User;

describe('as an authenticated user', function () {
    beforeEach(function () {
        $this->actingAs(User::factory()->create());
    });

    test('a lead\'s message templates are filled with its variables', function () {
        $lead = Lead::factory()->create(['company_name' => 'Padaria do João', 'city' => 'Recife']);
        $template = MessageTemplate::factory()->create(['name' => 'Primeiro contato', 'content' => 'Olá {nome}, tudo bem em {cidade}?']);

        $response = $this->getJson(route('leads.message-templates.index', $lead));

        $response->assertOk()->assertExactJson([
            'messageTemplates' => [
                ['id' => $template->id, 'name' => 'Primeiro contato', 'renderedContent' => 'Olá Padaria do João, tudo bem em Recife?'],
            ],
        ]);
    });

    test('the list is empty when the user has no templates, even if others do', function () {
        MessageTemplate::factory()->create(['user_id' => User::factory()->create()->id]);
        $lead = Lead::factory()->create();

        $response = $this->getJson(route('leads.message-templates.index', $lead));

        $response->assertOk()->assertExactJson(['messageTemplates' => []]);
    });

    test('another user\'s lead cannot be read', function () {
        $lead = Lead::factory()->create(['user_id' => User::factory()->create()->id]);
        MessageTemplate::factory()->create();

        $response = $this->getJson(route('leads.message-templates.index', $lead));

        $response->assertNotFound();
    });
});

test('guests cannot read a lead\'s message templates', function () {
    $lead = Lead::factory()->create(['user_id' => User::factory()->create()->id]);

    $this->getJson(route('leads.message-templates.index', $lead))->assertUnauthorized();
});
