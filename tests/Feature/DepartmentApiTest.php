<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use App\Models\User;
use App\Models\Tenant\User as TenantUser;
use App\Models\Tenant\Department;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Facades\Cache;

class DepartmentApiTest extends TestCase
{
    use RefreshDatabase, WithFaker;
    
    protected $tenancy = true;
    
    private TenantUser $adminUser;
    private Department $testDepartment;
    
    protected function setUp(): void
    {
        parent::setUp();
        
        // Crear usuario administrador con permisos
        $this->adminUser = TenantUser::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@test.com',
        ]);
        
        // Crear rol y permisos necesarios
        $adminRole = Role::create(['name' => 'admin', 'guard_name' => 'tenant_sanctum']);
        
        $permissions = [
            'view-departments',
            'manage-departments',
        ];
        
        foreach ($permissions as $permissionName) {
            $permission = Permission::create(['name' => $permissionName, 'guard_name' => 'tenant_sanctum']);
            $adminRole->givePermissionTo($permission);
        }
        
        $this->adminUser->assignRole($adminRole);
        
        // Crear departamento de prueba
        $this->testDepartment = Department::create([
            'name' => 'Test Department',
            'code' => 'TEST001',
            'description' => 'Department for testing',
            'is_active' => true,
        ]);
        
        // Autenticar usuario
        Sanctum::actingAs($this->adminUser, [], 'tenant_sanctum');
    }
    
    /** @test */
    public function it_can_list_departments()
    {
        $response = $this->getJson('/api/departments');
        
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'data' => [
                            '*' => [
                                'id',
                                'name',
                                'code',
                                'description',
                                'hierarchy',
                                'manager',
                                'parent_id',
                                'cost_center_code',
                                'budget',
                                'is_active',
                                'users_count',
                                'positions_count',
                                'employee_summary',
                                'created_at',
                                'updated_at',
                            ]
                        ],
                        'current_page',
                        'per_page',
                        'total',
                    ],
                    'tenant_id'
                ]);
        
        $this->assertTrue($response->json('success'));
        $this->assertGreaterThan(0, count($response->json('data.data')));
    }
    
    /** @test */
    public function it_can_search_departments()
    {
        $response = $this->getJson('/api/departments?search=Test');
        
        $response->assertStatus(200);
        
        $departments = $response->json('data.data');
        foreach ($departments as $department) {
            $this->assertTrue(
                stripos($department['name'], 'Test') !== false ||
                stripos($department['code'], 'Test') !== false ||
                stripos($department['description'], 'Test') !== false
            );
        }
    }
    
    /** @test */
    public function it_can_filter_departments_by_status()
    {
        // Crear departamento inactivo
        Department::create([
            'name' => 'Inactive Department',
            'code' => 'INACTIVE',
            'is_active' => false,
        ]);
        
        $response = $this->getJson('/api/departments?is_active=1');
        
        $response->assertStatus(200);
        
        $departments = $response->json('data.data');
        foreach ($departments as $department) {
            $this->assertTrue($department['is_active']);
        }
    }
    
    /** @test */
    public function it_can_create_department()
    {
        $departmentData = [
            'name' => 'New Department',
            'code' => 'NEW001',
            'description' => 'A new department for testing',
            'cost_center_code' => 'CC001',
            'budget' => 50000.00,
            'is_active' => true,
        ];
        
        $response = $this->postJson('/api/departments', $departmentData);
        
        $response->assertStatus(201)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'id',
                        'name',
                        'code',
                        'description',
                        'hierarchy',
                        'manager',
                        'parent_id',
                        'cost_center_code',
                        'budget',
                        'settings',
                        'is_active',
                        'employee_summary',
                        'created_at',
                        'updated_at',
                    ],
                    'tenant_id'
                ]);
        
        $this->assertTrue($response->json('success'));
        $this->assertEquals('New Department', $response->json('data.name'));
        
        // Verificar que se creó en la base de datos
        $this->assertDatabaseHas('departments', [
            'name' => 'New Department',
            'code' => 'NEW001',
        ]);
    }
    
    /** @test */
    public function it_auto_generates_code_when_not_provided()
    {
        $departmentData = [
            'name' => 'Auto Code Department',
            'description' => 'Department with auto-generated code',
            'is_active' => true,
        ];
        
        $response = $this->postJson('/api/departments', $departmentData);
        
        $response->assertStatus(201);
        
        $code = $response->json('data.code');
        $this->assertNotNull($code);
        $this->assertStringStartsWith('AUT', $code); // Based on "Auto Code Department"
    }
    
    /** @test */
    public function it_validates_required_fields_when_creating()
    {
        $response = $this->postJson('/api/departments', []);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['name']);
    }
    
    /** @test */
    public function it_validates_unique_code_when_creating()
    {
        $departmentData = [
            'name' => 'Duplicate Code Department',
            'code' => $this->testDepartment->code, // Usar código existente
        ];
        
        $response = $this->postJson('/api/departments', $departmentData);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['code']);
    }
    
    /** @test */
    public function it_can_show_specific_department()
    {
        $response = $this->getJson("/api/departments/{$this->testDepartment->id}");
        
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'id',
                        'name',
                        'code',
                        'description',
                        'hierarchy',
                        'manager',
                        'parent',
                        'children',
                        'users',
                        'positions',
                        'parent_id',
                        'cost_center_code',
                        'budget',
                        'settings',
                        'is_active',
                        'employee_summary',
                        'created_at',
                        'updated_at',
                    ],
                    'tenant_id'
                ]);
        
        $this->assertTrue($response->json('success'));
        $this->assertEquals($this->testDepartment->id, $response->json('data.id'));
    }
    
    /** @test */
    public function it_returns_404_for_non_existent_department()
    {
        $response = $this->getJson('/api/departments/999999');
        
        $response->assertStatus(404);
    }
    
    /** @test */
    public function it_can_update_department()
    {
        $updateData = [
            'name' => 'Updated Department Name',
            'description' => 'Updated description',
            'budget' => 75000.00,
            'is_active' => true,
        ];
        
        $response = $this->putJson("/api/departments/{$this->testDepartment->id}", $updateData);
        
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'id',
                        'name',
                        'code',
                        'description',
                        'hierarchy',
                        'manager',
                        'parent_id',
                        'cost_center_code',
                        'budget',
                        'settings',
                        'is_active',
                        'employee_summary',
                        'created_at',
                        'updated_at',
                    ],
                    'tenant_id'
                ]);
        
        $this->assertTrue($response->json('success'));
        $this->assertEquals('Updated Department Name', $response->json('data.name'));
        
        // Verificar que se actualizó en la base de datos
        $this->testDepartment->refresh();
        $this->assertEquals('Updated Department Name', $this->testDepartment->name);
        $this->assertEquals(75000.00, $this->testDepartment->budget);
    }
    
    /** @test */
    public function it_can_assign_manager_to_department()
    {
        $manager = TenantUser::factory()->create([
            'name' => 'Department Manager',
            'employee_code' => 'MGR001',
        ]);
        
        $updateData = [
            'name' => $this->testDepartment->name,
            'manager_id' => $manager->id,
        ];
        
        $response = $this->putJson("/api/departments/{$this->testDepartment->id}", $updateData);
        
        $response->assertStatus(200);
        $this->assertEquals($manager->id, $response->json('data.manager.id'));
        
        // Verificar en la base de datos
        $this->testDepartment->refresh();
        $this->assertEquals($manager->id, $this->testDepartment->manager_id);
    }
    
    /** @test */
    public function it_prevents_circular_hierarchy()
    {
        // Crear departamento hijo
        $childDepartment = Department::create([
            'name' => 'Child Department',
            'code' => 'CHILD',
            'parent_id' => $this->testDepartment->id,
        ]);
        
        // Intentar hacer que el padre sea hijo del hijo (crear ciclo)
        $updateData = [
            'name' => $this->testDepartment->name,
            'parent_id' => $childDepartment->id,
        ];
        
        $response = $this->putJson("/api/departments/{$this->testDepartment->id}", $updateData);
        
        $response->assertStatus(422);
        $this->assertStringContainsString('ciclo', $response->json('message'));
    }
    
    /** @test */
    public function it_prevents_assigning_manager_with_existing_department()
    {
        // Crear otro departamento
        $otherDepartment = Department::create([
            'name' => 'Other Department',
            'code' => 'OTHER',
        ]);
        
        // Crear manager y asignarlo al otro departamento
        $manager = TenantUser::factory()->create();
        $otherDepartment->update(['manager_id' => $manager->id]);
        
        // Intentar asignar el mismo manager a nuestro departamento
        $updateData = [
            'name' => $this->testDepartment->name,
            'manager_id' => $manager->id,
        ];
        
        $response = $this->putJson("/api/departments/{$this->testDepartment->id}", $updateData);
        
        $response->assertStatus(422);
        $this->assertStringContainsString('gerente de otro departamento', $response->json('message'));
    }
    
    /** @test */
    public function it_can_delete_department()
    {
        $department = Department::create([
            'name' => 'Department to Delete',
            'code' => 'DELETE',
        ]);
        
        $response = $this->deleteJson("/api/departments/{$department->id}");
        
        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                ]);
        
        $this->assertStringContainsString('eliminado exitosamente', $response->json('message'));
        
        // Verificar que se eliminó (soft delete)
        $this->assertSoftDeleted('departments', ['id' => $department->id]);
    }
    
    /** @test */
    public function it_prevents_deleting_department_with_children()
    {
        // Crear departamento hijo
        Department::create([
            'name' => 'Child Department',
            'code' => 'CHILD',
            'parent_id' => $this->testDepartment->id,
        ]);
        
        $response = $this->deleteJson("/api/departments/{$this->testDepartment->id}");
        
        $response->assertStatus(409);
        $this->assertStringContainsString('subdepartamentos', $response->json('message'));
    }
    
    /** @test */
    public function it_prevents_deleting_department_with_users()
    {
        // Asignar un usuario al departamento
        $user = TenantUser::factory()->create(['department_id' => $this->testDepartment->id]);
        
        $response = $this->deleteJson("/api/departments/{$this->testDepartment->id}");
        
        $response->assertStatus(409);
        $this->assertStringContainsString('usuarios asignados', $response->json('message'));
    }
    
    /** @test */
    public function it_requires_authentication()
    {
        // Desautenticar
        $this->withoutMiddleware();
        
        $response = $this->getJson('/api/departments');
        
        $response->assertStatus(401);
    }
    
    /** @test */
    public function it_requires_proper_permissions()
    {
        // Crear usuario sin permisos
        $limitedUser = TenantUser::factory()->create();
        $limitedRole = Role::create(['name' => 'limited', 'guard_name' => 'tenant_sanctum']);
        $limitedUser->assignRole($limitedRole);
        
        Sanctum::actingAs($limitedUser, [], 'tenant_sanctum');
        
        $response = $this->getJson('/api/departments');
        
        $response->assertStatus(403);
    }
    
    /** @test */
    public function it_clears_cache_when_creating_department()
    {
        Cache::shouldReceive('tags')
              ->with(['departments', 'users'])
              ->andReturnSelf()
              ->shouldReceive('flush')
              ->once();
        
        $departmentData = [
            'name' => 'Cache Test Department',
            'code' => 'CACHE',
        ];
        
        $this->postJson('/api/departments', $departmentData);
    }
    
    /** @test */
    public function it_handles_pagination_correctly()
    {
        // Crear múltiples departamentos
        Department::factory()->count(25)->create();
        
        $response = $this->getJson('/api/departments?per_page=10&page=1');
        
        $response->assertStatus(200);
        
        $data = $response->json('data');
        $this->assertLessThanOrEqual(10, count($data['data']));
        $this->assertEquals(1, $data['current_page']);
        $this->assertGreaterThan(25, $data['total']);
    }
    
    /** @test */
    public function it_limits_per_page_parameter()
    {
        $response = $this->getJson('/api/departments?per_page=200');
        
        $response->assertStatus(200);
        
        $data = $response->json('data');
        $this->assertLessThanOrEqual(100, count($data['data'])); // Max 100 per page
    }
    
    /** @test */
    public function it_can_get_hierarchy_view()
    {
        // Crear jerarquía de departamentos
        $parent = Department::create(['name' => 'Parent', 'code' => 'PARENT']);
        $child = Department::create(['name' => 'Child', 'code' => 'CHILD', 'parent_id' => $parent->id]);
        
        $response = $this->getJson('/api/departments?with_hierarchy=true');
        
        $response->assertStatus(200);
        
        $departments = collect($response->json('data'));
        $childDept = $departments->firstWhere('id', $child->id);
        
        $this->assertStringContainsString('Parent > Child', $childDept['hierarchy']);
    }
    
    /** @test */
    public function it_validates_budget_format()
    {
        $departmentData = [
            'name' => 'Budget Test',
            'budget' => 'invalid-budget',
        ];
        
        $response = $this->postJson('/api/departments', $departmentData);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['budget']);
    }
    
    /** @test */
    public function it_handles_manager_assignment_correctly()
    {
        $manager = TenantUser::factory()->create([
            'name' => 'Test Manager',
            'employee_code' => 'MGR001',
        ]);
        
        $departmentData = [
            'name' => 'Managed Department',
            'code' => 'MANAGED',
            'manager_id' => $manager->id,
        ];
        
        $response = $this->postJson('/api/departments', $departmentData);
        
        $response->assertStatus(201);
        
        $responseData = $response->json('data');
        $this->assertEquals($manager->id, $responseData['manager']['id']);
        $this->assertEquals($manager->name, $responseData['manager']['name']);
    }
    
    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }
}