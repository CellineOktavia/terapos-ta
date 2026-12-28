<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_co_owner_cannot_access_user_management_routes(): void
    {
        $coOwner = User::factory()->create(['role' => 'co_owner']);

        $this->actingAs($coOwner)->get(route('users.index'))->assertForbidden();
        $this->actingAs($coOwner)->post(route('users.store'), [])->assertForbidden();
    }

    public function test_owner_can_create_more_accounts_than_the_initial_two(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);

        $this->actingAs($owner)->post(route('users.store'), [
            'name' => 'Kasir Baru',
            'email' => 'kasir@example.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'role' => 'co_owner',
            'aktif' => 1,
        ])->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'kasir@example.test',
            'role' => 'co_owner',
            'aktif' => true,
        ]);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_user_forms_keep_password_fields_blank_and_do_not_prefill_owner_credentials(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $managedUser = User::factory()->create(['role' => 'co_owner']);

        $this->actingAs($owner)->get(route('users.create'))
            ->assertOk()
            ->assertDontSee($owner->email)
            ->assertSee('autocomplete="new-password"', false)
            ->assertSee('id="email" type="email" name="email"', false)
            ->assertSee('id="password" type="password" name="password"', false)
            ->assertSee('Pilih role user');

        $this->get(route('users.edit', $managedUser))
            ->assertOk()
            ->assertSee($managedUser->name)
            ->assertSee($managedUser->email)
            ->assertSee('Kosongkan password jika tidak ingin mengubah password akun.')
            ->assertDontSee('value="' . e($managedUser->password) . '"', false);
    }

    public function test_edit_user_without_a_password_keeps_existing_hash_and_invalid_password_is_not_flashed(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $managedUser = User::factory()->create([
            'role' => 'co_owner',
            'password' => 'old-password-123',
        ]);
        $existingHash = $managedUser->password;
        $this->actingAs($owner);

        $this->put(route('users.update', $managedUser), [
            'name' => 'Co-Owner Diperbarui',
            'email' => $managedUser->email,
            'role' => 'co_owner',
            'aktif' => 1,
            'password' => '',
            'password_confirmation' => '',
        ])->assertRedirect(route('users.index'));

        $this->assertSame($existingHash, $managedUser->fresh()->password);
        $this->assertTrue(Hash::check('old-password-123', $managedUser->fresh()->password));

        $this->from(route('users.edit', $managedUser))->put(route('users.update', $managedUser), [
            'name' => $managedUser->name,
            'email' => $managedUser->email,
            'role' => 'co_owner',
            'aktif' => 1,
            'password' => 'new-password-123',
            'password_confirmation' => 'mismatch',
        ])->assertSessionHasErrors('password')
            ->assertSessionHas('_old_input', fn (array $input) =>
                !array_key_exists('password', $input) && !array_key_exists('password_confirmation', $input)
            );
    }

    public function test_owner_cannot_deactivate_self_or_last_active_owner(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $this->actingAs($owner);

        $this->patch(route('users.status', $owner))
            ->assertSessionHasErrors('aktif');

        $this->put(route('users.update', $owner), [
            'name' => $owner->name,
            'email' => $owner->email,
            'role' => 'co_owner',
            'aktif' => 1,
        ])->assertSessionHasErrors('role');

        $this->assertTrue($owner->fresh()->aktif);
        $this->assertSame('owner', $owner->fresh()->role);
    }

    public function test_user_index_shows_database_summary_and_uses_shared_status_confirmation(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        User::factory()->create(['role' => 'co_owner', 'aktif' => true]);
        User::factory()->create(['role' => 'co_owner', 'aktif' => false]);

        $this->actingAs($owner)->get(route('users.index'))
            ->assertOk()
            ->assertSee('Total User')
            ->assertSee('User Aktif')
            ->assertSee('User Nonaktif')
            ->assertSee('data-terapos-confirm-title="Nonaktifkan User?"', false)
            ->assertSee('aria-label="Nonaktifkan user', false)
            ->assertDontSee('window.confirm', false);
    }

    public function test_deactivated_user_cannot_continue_using_an_existing_session(): void
    {
        $disabled = User::factory()->create(['role' => 'co_owner', 'aktif' => false]);

        $this->actingAs($disabled)->get(route('produk.index'))
            ->assertRedirect(route('login'));
    }
}
