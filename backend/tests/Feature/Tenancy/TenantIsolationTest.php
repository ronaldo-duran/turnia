<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Tests\Feature\Tenancy;

use App\Enums\SubjectType;
use App\Enums\UserRole;
use App\Http\Middleware\SetTenantFromUser;
use App\Models\Contact;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\TenantModel;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantNotResolved;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    /** @return iterable<string, array{class-string<TenantModel>}> */
    public static function tenantModels(): iterable
    {
        foreach (glob(__DIR__.'/../../../app/Models/*.php') ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            if (is_subclass_of($class, TenantModel::class)) {
                yield basename($file, '.php') => [$class];
            }
        }
    }

    /** @param class-string<TenantModel> $class */
    #[DataProvider('tenantModels')]
    public function test_every_tenant_model_is_scoped_to_the_current_tenant(string $class): void
    {
        $this->actingInTenant($tenant = $this->makeTenant());

        $sql = $class::query()->toRawSql();

        $this->assertStringContainsString('"tenant_id" = '.$tenant->id, $sql);
    }

    public function test_every_table_with_tenant_id_has_a_scoped_model(): void
    {
        $modelTables = array_map(fn (array $m) => (new $m[0])->getTable(), iterator_to_array(self::tenantModels(), false));
        // users: looked up by email at login. professional_service: pivot, only reachable from scoped models.
        // service_accounts: read during authentication, before a tenant is known.
        $exempt = ['users', 'professional_service', 'service_accounts'];

        foreach (Schema::getTables(schema: 'public') as $table) {
            if (Schema::hasColumn($table['name'], 'tenant_id') && ! in_array($table['name'], $exempt, true)) {
                $this->assertContains($table['name'], $modelTables);
            }
        }
    }

    public function test_a_tenant_never_sees_another_tenants_rows(): void
    {
        [$a, $b] = Tenant::factory()->count(2)->create();
        $contactA = $this->inTenant($a, fn () => Contact::factory()->create());

        $this->actingInTenant($b);

        $this->assertSame(0, Contact::count());
        $this->assertNull(Contact::find($contactA->id));
        $this->assertSame(0, Contact::whereKey($contactA->id)->update(['name' => 'hacked']));
        $this->assertSame(0, Contact::whereKey($contactA->id)->delete());
    }

    public function test_querying_without_a_tenant_fails_instead_of_returning_everything(): void
    {
        $this->expectException(TenantNotResolved::class);

        Contact::all();
    }

    public function test_writing_to_another_tenant_is_blocked(): void
    {
        [$a, $b] = Tenant::factory()->count(2)->create();
        $this->actingInTenant($b);

        $this->expectException(LogicException::class);

        Contact::factory()->make()->forceFill(['tenant_id' => $a->id])->save();
    }

    public function test_the_database_rejects_references_across_tenants(): void
    {
        [$a, $b] = Tenant::factory()->count(2)->create();
        $contactA = $this->inTenant($a, fn () => Contact::factory()->create());

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('subjects_contact_id_tenant_id_foreign');

        DB::table('subjects')->insert([
            'tenant_id' => $b->id, 'contact_id' => $contactA->id, 'type' => SubjectType::Pet->value, 'name' => 'Nala',
        ]);
    }

    public function test_the_same_phone_can_exist_in_two_tenants_but_not_twice_in_one(): void
    {
        [$a, $b] = Tenant::factory()->count(2)->create();
        $this->inTenant($a, fn () => Contact::factory()->create(['phone' => '+573995550001']));
        $this->inTenant($b, fn () => Contact::factory()->create(['phone' => '+573995550001']));

        $this->expectException(QueryException::class);
        $this->inTenant($a, fn () => Contact::factory()->create(['phone' => '+573995550001']));
    }

    public function test_the_context_is_restored_after_run_even_when_it_throws(): void
    {
        [$a, $b] = Tenant::factory()->count(2)->create();
        $this->actingInTenant($a);

        try {
            $this->inTenant($b, fn () => throw new LogicException('boom'));
        } catch (LogicException) {
        }

        $this->assertTrue(app(TenantContext::class)->require()->is($a));
    }

    public function test_panel_middleware_takes_the_tenant_from_the_user(): void
    {
        Route::middleware(['web', SetTenantFromUser::class])
            ->get('/_tenant', fn (TenantContext $context) => $context->require()->slug);
        [$a, $b] = Tenant::factory()->count(2)->create();

        $this->actingAs($this->makeUser($a, UserRole::Staff))
            ->withHeader('X-Tenant', $b->slug)
            ->get('/_tenant')->assertOk()->assertSee($a->slug);

        $this->actingAs($this->makeUser(null, UserRole::Superadmin))->get('/_tenant')->assertForbidden();

        $inactive = $this->makeUser($a, UserRole::Staff);
        $inactive->update(['active' => false]);
        $this->actingAs($inactive)->get('/_tenant')->assertForbidden();
    }

    public function test_subject_attributes_column_round_trips(): void
    {
        $this->actingInTenant($this->makeTenant());
        $subject = Subject::factory()->create(['attributes' => ['species' => 'gato', 'allergies' => ['pollo']]]);

        $this->assertSame(['species' => 'gato', 'allergies' => ['pollo']], $subject->fresh()?->details());
    }
}
