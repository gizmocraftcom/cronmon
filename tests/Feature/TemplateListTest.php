<?php

namespace Tests\Feature;

use App\Http\Livewire\TemplateList;
use App\Models\Template;
use App\Models\User;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TemplateListTest extends TestCase
{
    #[Test]
    public function the_template_index_page_renders_the_livewire_component()
    {
        $user = User::factory()->create();

        // assertSeeLivewire is registered as a TestResponse macro at runtime by Livewire, so PHPStan cannot see it.
        // @phpstan-ignore method.notFound
        $this->actingAs($user)->get(route('template.index'))->assertOk()->assertSeeLivewire('template-list');
    }

    #[Test]
    public function the_template_list_can_be_filtered_by_name()
    {
        $user = User::factory()->create();
        Template::factory()->create(['user_id' => $user->id, 'name' => 'Nightly backup']);
        Template::factory()->create(['user_id' => $user->id, 'name' => 'Weekly report']);

        Livewire::actingAs($user)->test(TemplateList::class)
            ->assertSee('Nightly backup')
            ->assertSee('Weekly report')
            ->set('filter', 'Nightly')
            ->assertSee('Nightly backup')
            ->assertDontSee('Weekly report');
    }
}
