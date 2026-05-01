<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Facades\Cache;

class RoleApiTest extends TestCase
{
    use RefreshDatabase, WithFaker;
    
    protected $tenancy = true;
    
    private User $user;
    private Role $testRole;
    private Permission $testPermission;
    
    protected function setUp(): void
    {
        parent::setUp();
        
        // Crear usuario de prueba
        $this->user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
        
        // Crear rol y permiso de prueba
        $this->testRole = Role::create([
            'name' => 'test-role',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $this->testPermission = Permission::create([
            'name' => 'test-permission',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        // Dar permisos necesarios al usuario
        $adminRole = Role::create([
            'name' => 'admin',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $manageRolesPermission = Permission::create([
            'name' => 'manage-roles',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $viewRolesPermission = Permission::create([
            'name' => 'view-roles',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $adminRole->givePermissionTo([$manageRolesPermission, $viewRolesPermission]);
        $this->user->assignRole($adminRole);
        
        // Autenticar usuario con Sanctum
        Sanctum::actingAs($this->user, [], 'tenant_sanctum');
    }
    
    /** @test */
    public function it_can_list_roles()
    {
        $response = $this->getJson('/api/roles');
        
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'data' => [
                            '*' => [
                                'id',
                                'name',
                                'description',
                                'guard_name',
                                'permissions_count',
                                'permissions',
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
    public function it_can_list_roles_with_search_filter()
    {
        $response = $this->getJson('/api/roles?search=test');
        
        $response->assertStatus(200);
        
        $roles = $response->json('data.data');
        foreach ($roles as $role) {
            $this->assertTrue(
                stripos($role['name'], 'test') !== false ||
                stripos($role['description'], 'test') !== false
            );
        }
    }
    
    /** @test */
    public function it_can_create_a_role()
    {
        $roleData = [
            'name' => 'new-test-role',
            'description' => 'A new test role',
            'guard_name' => 'tenant_sanctum',
            'permissions' => [$this->testPermission->id],
        ];
        
        $response = $this->postJson('/api/roles', $roleData);
        
        $response->assertStatus(201)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'id',
                        'name',
                        'description',
                        'guard_name',
                        'permissions',
                        'created_at',
                    ]
                ]);
        
        $this->assertTrue($response->json('success'));
        $this->assertEquals('new-test-role', $response->json('data.name'));
        $this->assertEquals('A new test role', $response->json('data.description'));
        
        // Verificar en la base de datos
        $this->assertDatabaseHas('roles', [
            'name' => 'new-test-role',
            'description' => 'A new test role',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        // Verificar que el permiso fue asignado
        $createdRole = Role::where('name', 'new-test-role')->first();
        $this->assertTrue($createdRole->hasPermissionTo($this->testPermission));
    }
    
    /** @test */
    public function it_validates_required_fields_when_creating_role()
    {
        $response = $this->postJson('/api/roles', []);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['name']);
    }
    
    /** @test */
    public function it_validates_unique_role_name_when_creating()
    {
        $roleData = [
            'name' => $this->testRole->name,
            'description' => 'Duplicate name role',
        ];
        
        $response = $this->postJson('/api/roles', $roleData);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['name']);
    }
    
    /** @test */
    public function it_can_show_a_specific_role()
    {
        $response = $this->getJson("/api/roles/{$this->testRole->id}");
        
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'id',
                        'name',
                        'description',
                        'guard_name',
                        'permissions',
                        'users_count',
                        'users',
                        'created_at',
                        'updated_at',
                    ]
                ]);
        
        $this->assertTrue($response->json('success'));
        $this->assertEquals($this->testRole->name, $response->json('data.name'));
    }
    
    /** @test */
    public function it_returns_404_for_non_existent_role()
    {
        $response = $this->getJson('/api/roles/999999');
        
        $response->assertStatus(404)
                ->assertJson([
                    'success' => false,
                    'message' => 'Rol no encontrado',
                ]);
    }
    
    /** @test */
    public function it_can_update_a_role()
    {
        $updateData = [
            'name' => 'updated-test-role',
            'description' => 'Updated description',
            'permissions' => [$this->testPermission->id],
        ];
        
        $response = $this->putJson("/api/roles/{$this->testRole->id}", $updateData);
        
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'id',
                        'name',
                        'description',
                        'guard_name',
                        'permissions',
                        'updated_at',
                    ]
                ]);
        
        $this->assertTrue($response->json('success'));
        $this->assertEquals('updated-test-role', $response->json('data.name'));
        $this->assertEquals('Updated description', $response->json('data.description'));
        
        // Verificar en la base de datos
        $this->assertDatabaseHas('roles', [
            'id' => $this->testRole->id,
            'name' => 'updated-test-role',
            'description' => 'Updated description',
        ]);
    }
    
    /** @test */
    public function it_prevents_updating_system_roles()
    {
        $systemRole = Role::create([
            'name' => 'super-admin',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $updateData = [
            'name' => 'hacked-super-admin',
            'description' => 'Trying to hack system role',
        ];
        
        $response = $this->putJson("/api/roles/{$systemRole->id}", $updateData);
        
        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'No se puede modificar un rol del sistema',
                ]);
    }
    
    /** @test */
    public function it_can_delete_a_role()
    {
        $roleToDelete = Role::create([
            'name' => 'deletable-role',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $response = $this->deleteJson("/api/roles/{$roleToDelete->id}");
        
        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Rol eliminado exitosamente',
                ]);
        
        // Verificar que fue eliminado de la base de datos
        $this->assertDatabaseMissing('roles', [
            'id' => $roleToDelete->id,
        ]);
    }
    
    /** @test */
    public function it_prevents_deleting_system_roles()
    {
        $systemRole = Role::create([
            'name' => 'admin',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $response = $this->deleteJson("/api/roles/{$systemRole->id}");
        
        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'No se puede eliminar un rol del sistema',
                ]);
        
        // Verificar que NO fue eliminado
        $this->assertDatabaseHas('roles', [
            'id' => $systemRole->id,
        ]);
    }
    
    /** @test */
    public function it_prevents_deleting_role_with_assigned_users()
    {
        // Asignar el rol de prueba al usuario
        $this->user->assignRole($this->testRole);
        
        $response = $this->deleteJson("/api/roles/{$this->testRole->id}");
        
        $response->assertStatus(409)
                ->assertJsonFragment([
                    'success' => false,
                ]);
        
        $this->assertStringContainsString('usuarios asignados', $response->json('message'));
        
        // Verificar que NO fue eliminado
        $this->assertDatabaseHas('roles', [
            'id' => $this->testRole->id,
        ]);
    }
    
    /** @test */
    public function it_can_assign_permissions_to_role()
    {
        $additionalPermission = Permission::create([
            'name' => 'additional-permission',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $permissionsData = [
            'permissions' => [$this->testPermission->id, $additionalPermission->id],
        ];
        
        $response = $this->postJson("/api/roles/{$this->testRole->id}/permissions/assign", $permissionsData);
        
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'role',
                        'permissions',
                    ]
                ]);
        
        $this->assertTrue($response->json('success'));
        
        // Verificar que los permisos fueron asignados
        $this->testRole->refresh();
        $this->assertTrue($this->testRole->hasPermissionTo($this->testPermission));
        $this->assertTrue($this->testRole->hasPermissionTo($additionalPermission));
    }
    
    /** @test */
    public function it_can_revoke_permissions_from_role()
    {
        // Primero asignar permisos
        $this->testRole->givePermissionTo($this->testPermission);
        
        $permissionsData = [
            'permissions' => [$this->testPermission->id],
        ];
        
        $response = $this->postJson("/api/roles/{$this->testRole->id}/permissions/revoke", $permissionsData);
        
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'role',
                        'permissions',
                    ]
                ]);
        
        $this->assertTrue($response->json('success'));
        
        // Verificar que el permiso fue revocado
        $this->testRole->refresh();
        $this->assertFalse($this->testRole->hasPermissionTo($this->testPermission));
    }
    
    /** @test */
    public function it_requires_authentication_for_role_management()
    {
        // Desautenticar usuario
        $this->withoutMiddleware();
        
        $response = $this->getJson('/api/roles');
        
        $response->assertStatus(401);
    }
    
    /** @test */
    public function it_requires_proper_permissions_for_role_creation()
    {
        // Crear un usuario sin permisos de gestión de roles
        $limitedUser = User::factory()->create();
        $limitedRole = Role::create([
            'name' => 'limited',
            'guard_name' => 'tenant_sanctum',
        ]);
        $limitedUser->assignRole($limitedRole);
        
        Sanctum::actingAs($limitedUser, [], 'tenant_sanctum');
        
        $roleData = [
            'name' => 'unauthorized-role',
            'description' => 'Should not be created',
        ];
        
        $response = $this->postJson('/api/roles', $roleData);
        
        $response->assertStatus(403);
    }
    
    /** @test */
    public function it_clears_cache_when_managing_roles()
    {
        // Configurar cache mock para verificar que se limpia
        Cache::shouldReceive('tags')
              ->with(['roles', 'permissions'])
              ->andReturnSelf()
              ->shouldReceive('flush')
              ->once();
        
        $roleData = [
            'name' => 'cache-test-role',
            'description' => 'Role for testing cache clearing',
        ];
        
        $this->postJson('/api/roles', $roleData);
        
        // El mock de Cache verificará que flush() fue llamado
    }
    
    /** @test */
    public function it_validates_permissions_array_when_assigning()
    {
        $invalidData = [
            'permissions' => ['invalid', 'permission', 'ids'],
        ];
        
        $response = $this->postJson("/api/roles/{$this->testRole->id}/permissions/assign", $invalidData);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['permissions.0', 'permissions.1', 'permissions.2']);
    }
    
    /** @test */
    public function it_handles_pagination_correctly()
    {
        // Crear múltiples roles para probar paginación
        Role::factory()->count(25)->create([
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $response = $this->getJson('/api/roles?per_page=10&page=1');
        
        $response->assertStatus(200);
        
        $data = $response->json('data');
        $this->assertLessThanOrEqual(10, count($data['data']));
        $this->assertEquals(1, $data['current_page']);
        $this->assertGreaterThan(25, $data['total']);
    }
    
    /** @test */
    public function it_limits_per_page_parameter()
    {
        $response = $this->getJson('/api/roles?per_page=200');
        
        $response->assertStatus(200);
        
        $data = $response->json('data');
        $this->assertLessThanOrEqual(100, count($data['data'])); // Max 100 per page
    }
    
    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }
}