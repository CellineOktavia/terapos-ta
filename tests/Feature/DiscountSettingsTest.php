<?php

namespace Tests\Feature;

use App\Models\DiscountSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscountSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_update_and_view_multiple_discount_policies_with_history(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'name' => 'Owner Uji']);
        $original = DiscountSetting::query()->findOrFail(1);
        $this->assertSame('Diskon Reguler', $original->nama_kebijakan);
        $this->assertSame(300000, (int) $original->minimum_purchase);
        $this->assertSame(5.0, (float) $original->percentage);
        $this->assertSame('gt', $original->condition_operator);

        $this->actingAs($owner)->get(route('diskon.edit'))
            ->assertOk()
            ->assertSee('Total Kebijakan Diskon')
            ->assertSee('Diskon Reguler')
            ->assertSee(route('diskon.create'));

        $this->post(route('diskon.store'), [
            'nama_kebijakan' => 'Diskon Belanja Besar',
            'is_active' => 1,
            'condition_operator' => 'gte',
            'minimum_purchase' => '1.500.000',
            'percentage' => '10',
        ])->assertRedirect();

        $largeRule = DiscountSetting::query()->where('nama_kebijakan', 'Diskon Belanja Besar')->sole();
        $this->assertDatabaseCount('discount_settings', 2);
        $this->assertDatabaseHas('discount_settings', [
            'id' => 1,
            'minimum_purchase' => 300000,
            'percentage' => 5,
            'condition_operator' => 'gt',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('discount_setting_histories', [
            'discount_setting_id' => $largeRule->id,
            'user_id' => $owner->id,
            'jenis_perubahan' => 'Dibuat',
        ]);

        $this->get(route('diskon.show', $largeRule))
            ->assertOk()
            ->assertSee('Riwayat Perubahan')
            ->assertSee('Diskon Belanja Besar');
        $this->get(route('diskon.rule.edit', $largeRule))
            ->assertOk()
            ->assertSee('name="nama_kebijakan"', false);

        $this->put(route('diskon.update', $largeRule), [
            'nama_kebijakan' => 'Diskon Belanja Besar Baru',
            'is_active' => 1,
            'condition_operator' => 'gte',
            'minimum_purchase' => '1500000',
            'percentage' => '12',
        ])->assertRedirect();

        $this->assertDatabaseHas('discount_settings', [
            'id' => $largeRule->id,
            'nama_kebijakan' => 'Diskon Belanja Besar Baru',
            'minimum_purchase' => 1500000,
            'percentage' => 12,
        ]);
        $this->assertDatabaseCount('discount_setting_histories', 2);
        $this->assertDatabaseHas('discount_setting_histories', [
            'discount_setting_id' => $largeRule->id,
            'jenis_perubahan' => 'Diperbarui',
        ]);
    }

    public function test_owner_can_deactivate_and_reactivate_a_policy_without_deleting_it(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $setting = DiscountSetting::query()->findOrFail(1);

        $this->actingAs($owner)->patch(route('diskon.status', $setting))->assertRedirect();
        $this->assertFalse($setting->fresh()->is_active);
        $this->assertDatabaseHas('discount_setting_histories', [
            'discount_setting_id' => $setting->id,
            'jenis_perubahan' => 'Dinonaktifkan',
        ]);

        $this->patch(route('diskon.status', $setting))->assertRedirect();
        $this->assertTrue($setting->fresh()->is_active);
        $this->assertDatabaseHas('discount_setting_histories', [
            'discount_setting_id' => $setting->id,
            'jenis_perubahan' => 'Diaktifkan kembali',
        ]);
        $this->assertDatabaseCount('discount_settings', 1);
        $this->assertDatabaseCount('discount_setting_histories', 2);
    }

    public function test_active_duplicate_rules_and_invalid_inputs_are_rejected(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $this->actingAs($owner);

        $this->from(route('diskon.create'))->post(route('diskon.store'), [
            'nama_kebijakan' => 'Duplikat',
            'is_active' => 1,
            'condition_operator' => 'gt',
            'minimum_purchase' => 300000,
            'percentage' => 5,
        ])->assertSessionHasErrors('minimum_purchase');

        $this->from(route('diskon.create'))->post(route('diskon.store'), [
            'nama_kebijakan' => '',
            'is_active' => 1,
            'condition_operator' => 'invalid',
            'minimum_purchase' => -1,
            'percentage' => 101,
        ])->assertSessionHasErrors(['nama_kebijakan', 'condition_operator', 'minimum_purchase', 'percentage']);

        $this->assertDatabaseCount('discount_settings', 1);
    }

    public function test_co_owner_cannot_manage_discount_policies_or_histories(): void
    {
        $coOwner = User::factory()->create(['role' => 'co_owner']);
        $setting = DiscountSetting::query()->findOrFail(1);

        $this->actingAs($coOwner)->get(route('diskon.edit'))->assertForbidden();
        $this->get(route('diskon.create'))->assertForbidden();
        $this->get(route('diskon.show', $setting))->assertForbidden();
        $this->get(route('diskon.rule.edit', $setting))->assertForbidden();
        $this->post(route('diskon.store'), [])->assertForbidden();
        $this->put(route('diskon.update', $setting), [])->assertForbidden();
        $this->patch(route('diskon.status', $setting))->assertForbidden();
    }

    public function test_inactive_rules_remain_in_the_policy_list_and_history(): void
    {
        $setting = DiscountSetting::query()->findOrFail(1);
        $setting->update(['is_active' => false]);

        $this->actingAs(User::factory()->create(['role' => 'owner']))
            ->get(route('diskon.edit'))
            ->assertOk()
            ->assertSee('Diskon Reguler')
            ->assertSee('Nonaktif');
    }
}
