<?php

namespace Tests\Feature;

use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HighSeverityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $name, Role $role): User
    {
        return User::create([
            'username' => $name, 'name' => $name, 'email' => "$name@example.test",
            'password' => Hash::make('password'), 'role_id' => $role->id, 'is_active' => true,
        ]);
    }

    private function managerAndSuper(): array
    {
        $super = Role::where('name', 'super_admin')->firstOrFail();
        $mgrRole = Role::create(['name' => 'um_only', 'display_name' => 'UM', 'description' => 'x']);
        $mgrRole->modules()->sync([Module::where('key', 'user_management')->firstOrFail()->id]);

        return [$this->user('mgr', $mgrRole->fresh()), $this->user('boss', $super), $mgrRole, $super];
    }

    public function test_user_manager_cannot_create_super_admin_user(): void
    {
        [$mgr, , , $super] = $this->managerAndSuper();

        $this->actingAs($mgr)->post(route('management.users.store'), [
            'username' => 'evil', 'email' => 'evil@example.test', 'password' => 'abcdef', 'role_id' => $super->id,
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['username' => 'evil']);
    }

    public function test_user_manager_cannot_touch_super_admin_accounts(): void
    {
        [$mgr, $boss] = $this->managerAndSuper();

        $this->actingAs($mgr)->patch(route('management.users.reset-password', $boss), [
            'password' => 'Hacked#12345', 'password_confirmation' => 'Hacked#12345',
        ])->assertForbidden();
        $this->actingAs($mgr)->patch(route('management.users.toggle-status', $boss))->assertForbidden();
        $this->actingAs($mgr)->delete(route('management.users.destroy', $boss))->assertForbidden();

        $boss->refresh();
        $this->assertTrue(Hash::check('password', $boss->password));
        $this->assertTrue($boss->is_active);
    }

    public function test_user_manager_cannot_self_grant_modules(): void
    {
        [$mgr, , $mgrRole] = $this->managerAndSuper();

        $this->actingAs($mgr)->post(route('management.roles.grant-modules', $mgrRole), [
            'modules' => Module::pluck('id')->all(),
        ])->assertForbidden();

        $this->assertSame(1, $mgrRole->modules()->count());
    }

    public function test_super_admin_can_still_manage_users_and_roles(): void
    {
        [, $boss, $mgrRole, $super] = $this->managerAndSuper();

        $this->actingAs($boss)->post(route('management.users.store'), [
            'username' => 'newsuper', 'email' => 'ns@example.test', 'password' => 'abcdef', 'role_id' => $super->id,
        ])->assertRedirect();
        $this->assertDatabaseHas('users', ['username' => 'newsuper']);

        $this->actingAs($boss)->post(route('management.roles.grant-modules', $mgrRole), [
            'modules' => Module::pluck('id')->all(),
        ])->assertRedirect();
        $this->assertSame(Module::count(), $mgrRole->modules()->count());
    }

    public function test_login_is_throttled_after_repeated_failures(): void
    {
        $role = Role::where('name', 'super_admin')->firstOrFail();
        $this->user('victim', $role);

        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')->post('/login', ['username' => 'victim', 'password' => "bad$i"])
                ->assertSessionHasErrors('username');
        }

        $this->post('/login', ['username' => 'victim', 'password' => 'password'])
            ->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_login_works_normally_and_resets_counter(): void
    {
        $this->user('okuser', Role::where('name', 'super_admin')->firstOrFail());

        $this->post('/login', ['username' => 'okuser', 'password' => 'bad']);
        $this->post('/login', ['username' => 'okuser', 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticated();
    }

    public function test_document_rejects_extreme_numbers(): void
    {
        $role = Role::where('name', 'super_admin')->firstOrFail();
        $admin = $this->user('doc', $role);
        $customer = \App\Models\Customer::create(['name' => 'C', 'tax_id_type' => 'NPWP16', 'default_tax_transaction_code' => '040']);

        foreach ([['item_qty' => ['1e308'], 'item_price' => ['1000']], ['item_qty' => ['1'], 'item_price' => ['1e308']]] as $i => $bad) {
            $this->actingAs($admin)->post(route('documents.store'), $bad + [
                'customer_id' => $customer->id, 'type' => 'INVOICE', 'document_number' => "X/$i", 'price_mode' => 'exclusive',
                'item_desc' => ['a'], 'item_type' => ['A'], 'item_unit' => ['Pcs'],
            ])->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_transaction_rejects_extreme_amount_and_date(): void
    {
        $role = Role::where('name', 'super_admin')->firstOrFail();
        $admin = $this->user('trx', $role);
        $cat = \App\Models\Category::create(['code' => '9-9999', 'name' => 'QA Test', 'type' => 'expense', 'is_tax_deductible' => true]);

        foreach ([['amount' => '1e308', 'transaction_date' => '2026-12-18'], ['amount' => '1000', 'transaction_date' => '0001-01-01']] as $bad) {
            $this->actingAs($admin)->post(route('transactions.store', ['type' => 'expense']), $bad + [
                'category_id' => $cat->id, 'payment_method' => 'Cash',
            ])->assertSessionHasErrors();
        }
    }

    public function test_medium_document_update_validation_and_transactions_route(): void
    {
        $admin = $this->user('med', Role::where('name', 'super_admin')->firstOrFail());
        $c = \App\Models\Customer::create(['name' => 'C', 'tax_id_type' => 'NPWP16', 'default_tax_transaction_code' => '040']);
        $doc = \App\Models\Document::create(['customer_id' => $c->id, 'type' => 'INVOICE', 'document_number' => 'M/1', 'date' => '2026-12-01', 'status' => 'DRAFT', 'total_amount' => 10]);
        $ok = ['customer_id' => $c->id, 'type' => 'INVOICE', 'document_number' => 'M/1', 'price_mode' => 'exclusive', 'status' => 'DRAFT',
            'item_desc' => ['a'], 'item_type' => ['A'], 'item_qty' => ['1'], 'item_unit' => ['Pcs'], 'item_price' => ['10']];

        $this->actingAs($admin)->put(route('documents.update', $doc), array_merge($ok, ['status' => 'HACKED']))->assertSessionHasErrors('status');
        $this->actingAs($admin)->put(route('documents.update', $doc), array_merge($ok, ['customer_id' => 999999]))->assertSessionHasErrors('customer_id');
        $this->actingAs($admin)->put(route('documents.update', $doc), array_merge($ok, ['type' => 'PO']))->assertSessionHasErrors('type');
        $this->actingAs($admin)->put(route('documents.update', $doc), array_merge($ok, ['item_desc' => ['a', 'b'], 'item_type' => ['A', 'A']]))->assertSessionHasErrors();
        $this->actingAs($admin)->put(route('documents.update', $doc), array_merge($ok, ['item_desc' => ['']]))->assertSessionHasErrors();
        $this->actingAs($admin)->put(route('documents.update', $doc), $ok)->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/documents?period[]=x')->assertOk();
        $this->actingAs($admin)->get('/transactions/1')->assertStatus(405);
    }

    public function test_low_security_headers_and_duplicate_customer_tax_id(): void
    {
        $this->get('/login')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeaderMissing('X-Powered-By');

        $admin = $this->user('low', Role::where('name', 'super_admin')->firstOrFail());
        $d = ['name' => 'A', 'tax_id_type' => 'NPWP16', 'default_tax_transaction_code' => '040', 'tax_id_number' => '0123.4567.8901.2345'];
        $this->actingAs($admin)->post(route('customers.store'), $d)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('customers.store'), array_merge($d, ['name' => 'B']))->assertSessionHasErrors('tax_id_number');
        $this->assertSame(1, \App\Models\Customer::count());
        $c = \App\Models\Customer::first();
        $this->actingAs($admin)->put(route('customers.update', $c), $d)->assertSessionHasNoErrors();
    }
}
