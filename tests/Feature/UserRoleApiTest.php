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

class UserRoleApiTest extends TestCase
{
    use RefreshDatabase, WithFaker;
    
    protected $tenancy = true;
    
    private User $adminUser;
    private User $testUser;
    private Role $testRole;
    private Permission $testPermission;
    
    protected function setUp(): void
    {
        parent::setUp();
        
        // Crear usuario administrador
        $this->adminUser = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
        ]);
        
        // Crear usuario de prueba
        $this->testUser = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
        
        // Crear rol y permiso de prueba
        $this->testRole = Role::create([
            'name' => 'test-role',
            'description' => 'Test role description',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $this->testPermission = Permission::create([
            'name' => 'test-permission',
            'description' => 'Test permission description',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        // Dar permisos necesarios al usuario administrador
        $adminRole = Role::create([
            'name' => 'admin',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $manageUserRolesPermission = Permission::create([
            'name' => 'manage-user-roles',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $viewUserRolesPermission = Permission::create([
            'name' => 'view-user-roles',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $adminRole->givePermissionTo([$manageUserRolesPermission, $viewUserRolesPermission]);
        $this->adminUser->assignRole($adminRole);
        
        // Autenticar usuario administrador con Sanctum
        Sanctum::actingAs($this->adminUser, [], 'tenant_sanctum');
    }
    
    /** @test */
    public function it_can_list_users_with_roles()
    {
        // Asignar rol al usuario de prueba
        $this->testUser->assignRole($this->testRole);
        
        $response = $this->getJson('/api/user-roles');
        
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'data' => [
                            '*' => [
                                'id',
                                'name',
                                'email',
                                'is_active',
                                'roles_count',
                                'roles',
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
    public function it_can_filter_users_by_role()
    {
        // Asignar rol específico al usuario de prueba
        $this->testUser->assignRole($this->testRole);
        
        $response = $this->getJson("/api/user-roles?role={$this->testRole->name}");
        
        $response->assertStatus(200);
        
        $users = $response->json('data.data');
        foreach ($users as $user) {
            $roleNames = array_column($user['roles'], 'name');
            $this->assertContains($this->testRole->name, $roleNames);
        }
    }
    
    /** @test */
    public function it_can_search_users()
    {
        $response = $this->getJson('/api/user-roles?search=test');
        
        $response->assertStatus(200);
        
        $users = $response->json('data.data');
        foreach ($users as $user) {
            $this->assertTrue(
                stripos($user['name'], 'test') !== false ||
                stripos($user['email'], 'test') !== false
            );
        }
    }
    
    /** @test */
    public function it_can_assign_role_to_user()
    {
        $roleData = [
            'user_id' => $this->testUser->id,
            'role_id' => $this->testRole->id,
        ];
        
        $response = $this->postJson('/api/user-roles', $roleData);
        
        $response->assertStatus(201)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'user' => [
                            'id',
                            'name',
                            'email',
                        ],
                        'role' => [
                            'id',
                            'name',
                            'description',
                        ],
                        'assigned_at',
                    ]
                ]);
        
        $this->assertTrue($response->json('success'));
        $this->assertEquals($this->testUser->id, $response->json('data.user.id'));
        $this->assertEquals($this->testRole->id, $response->json('data.role.id'));
        
        // Verificar que el rol fue asignado
        $this->testUser->refresh();
        $this->assertTrue($this->testUser->hasRole($this->testRole));
    }
    
    /** @test */
    public function it_prevents_assigning_duplicate_role()
    {
        // Asignar el rol primero
        $this->testUser->assignRole($this->testRole);
        
        $roleData = [
            'user_id' => $this->testUser->id,
            'role_id' => $this->testRole->id,
        ];
        
        $response = $this->postJson('/api/user-roles', $roleData);
        
        $response->assertStatus(409)
                ->assertJson([
                    'success' => false,
                    'message' => 'El usuario ya tiene asignado este rol',
                ]);
    }
    
    /** @test */
    public function it_validates_required_fields_when_assigning_role()
    {
        $response = $this->postJson('/api/user-roles', []);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['user_id', 'role_id']);
    }
    
    /** @test */
    public function it_validates_existing_user_and_role_when_assigning()
    {
        $roleData = [
            'user_id' => 999999, // Usuario inexistente
            'role_id' => 999999, // Rol inexistente
        ];
        
        $response = $this->postJson('/api/user-roles', $roleData);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['user_id', 'role_id']);
    }
    
    /** @test */
    public function it_can_show_user_roles_and_permissions()
    {
        // Asignar rol y permiso directo al usuario
        $this->testUser->assignRole($this->testRole);
        $this->testUser->givePermissionTo($this->testPermission);
        $this->testRole->givePermissionTo($this->testPermission);
        
        $response = $this->getJson("/api/user-roles/{$this->testUser->id}");
        
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'user' => [
                            'id',
                            'name',
                            'email',
                            'is_active',
                        ],
                        'roles' => [
                            '*' => [
                                'id',
                                'name',
                                'description',
                                'permissions',
                            ]
                        ],
                        'permissions' => [
                            'all',
                            'direct',
                            'via_roles',
                        ]
                    ]
                ]);
        
        $this->assertTrue($response->json('success'));
        $this->assertEquals($this->testUser->id, $response->json('data.user.id'));
        
        // Verificar que se incluyen permisos directos y vía roles
        $allPermissions = $response->json('data.permissions.all');
        $directPermissions = $response->json('data.permissions.direct');
        $viaRolesPermissions = $response->json('data.permissions.via_roles');
        
        $this->assertNotEmpty($allPermissions);
        $this->assertNotEmpty($directPermissions);
    }
    
    /** @test */
    public function it_returns_404_for_non_existent_user_when_showing()
    {
        $response = $this->getJson('/api/user-roles/999999');
        
        $response->assertStatus(404)
                ->assertJson([
                    'success' => false,
                    'message' => 'Usuario no encontrado',
                ]);
    }
    
    /** @test */
    public function it_can_update_user_roles()
    {
        // Crear roles adicionales
        $role1 = Role::create(['name' => 'role1', 'guard_name' => 'tenant_sanctum']);
        $role2 = Role::create(['name' => 'role2', 'guard_name' => 'tenant_sanctum']);
        
        // Asignar rol inicial
        $this->testUser->assignRole($this->testRole);
        
        $updateData = [
            'roles' => [$role1->id, $role2->id],
        ];
        
        $response = $this->putJson("/api/user-roles/{$this->testUser->id}", $updateData);
        
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'user' => [
                            'id',
                            'name',
                            'email',
                        ],
                        'roles',
                        'updated_at',
                    ]
                ]);
        
        $this->assertTrue($response->json('success'));
        
        // Verificar que los nuevos roles fueron asignados y el anterior fue removido
        $this->testUser->refresh();
        $this->assertTrue($this->testUser->hasRole($role1));
        $this->assertTrue($this->testUser->hasRole($role2));
        $this->assertFalse($this->testUser->hasRole($this->testRole));
    }
    
    /** @test */
    public function it_prevents_self_role_modification_for_super_admin()
    {
        // Crear un super-admin y autenticarlo
        $superAdmin = User::factory()->create();
        $superAdminRole = Role::create(['name' => 'super-admin', 'guard_name' => 'tenant_sanctum']);
        $superAdmin->assignRole($superAdminRole);
        
        Sanctum::actingAs($superAdmin, [], 'tenant_sanctum');
        
        $updateData = [
            'roles' => [$this->testRole->id],
        ];
        
        $response = $this->putJson("/api/user-roles/{$superAdmin->id}", $updateData);
        
        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'No puedes modificar tus propios roles de super administrador',
                ]);
    }
    
    /** @test */
    public function it_prevents_assigning_super_admin_role_without_permission()
    {
        // Crear usuario sin permisos de super-admin
        $regularAdmin = User::factory()->create();
        $regularRole = Role::create(['name' => 'regular-admin', 'guard_name' => 'tenant_sanctum']);
        $regularAdmin->assignRole($regularRole);
        
        Sanctum::actingAs($regularAdmin, [], 'tenant_sanctum');
        
        $superAdminRole = Role::create(['name' => 'super-admin', 'guard_name' => 'tenant_sanctum']);
        
        $updateData = [
            'roles' => [$superAdminRole->id],
        ];
        
        $response = $this->putJson("/api/user-roles/{$this->testUser->id}", $updateData);
        
        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'No tienes permisos para asignar el rol de super administrador',
                ]);
    }
    
    /** @test */
    public function it_validates_required_roles_array_when_updating()
    {
        $response = $this->putJson("/api/user-roles/{$this->testUser->id}", []);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['roles']);
    }
    
    /** @test */
    public function it_validates_roles_exist_when_updating()
    {
        $updateData = [
            'roles' => [999999, 999998], // Roles inexistentes
        ];
        
        $response = $this->putJson("/api/user-roles/{$this->testUser->id}", $updateData);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['roles.0', 'roles.1']);
    }
    
    /** @test */
    public function it_can_revoke_specific_role_from_user()
    {
        // Asignar múltiples roles al usuario
        $role1 = Role::create(['name' => 'role1', 'guard_name' => 'tenant_sanctum']);
        $role2 = Role::create(['name' => 'role2', 'guard_name' => 'tenant_sanctum']);
        
        $this->testUser->assignRole([$this->testRole, $role1, $role2]);
        
        $response = $this->deleteJson("/api/user-roles/{$this->testUser->id}/roles/{$this->testRole->id}");
        
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'user' => [
                            'id',
                            'name',
                            'email',
                        ],
                        'remaining_roles',
                    ]
                ]);
        
        $this->assertTrue($response->json('success'));
        $this->assertStringContainsString("Rol '{$this->testRole->name}' revocado exitosamente", $response->json('message'));
        
        // Verificar que solo el rol específico fue revocado
        $this->testUser->refresh();
        $this->assertFalse($this->testUser->hasRole($this->testRole));
        $this->assertTrue($this->testUser->hasRole($role1));
        $this->assertTrue($this->testUser->hasRole($role2));
    }
    
    /** @test */
    public function it_can_revoke_all_roles_from_user()
    {
        // Asignar múltiples roles al usuario
        $role1 = Role::create(['name' => 'role1', 'guard_name' => 'tenant_sanctum']);
        $role2 = Role::create(['name' => 'role2', 'guard_name' => 'tenant_sanctum']);
        
        $this->testUser->assignRole([$this->testRole, $role1, $role2]);
        
        $response = $this->deleteJson("/api/user-roles/{$this->testUser->id}");
        
        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Todos los roles revocados exitosamente',
                ]);
        
        // Verificar que todos los roles fueron revocados
        $this->testUser->refresh();
        $this->assertFalse($this->testUser->hasRole($this->testRole));
        $this->assertFalse($this->testUser->hasRole($role1));
        $this->assertFalse($this->testUser->hasRole($role2));
    }
    
    /** @test */
    public function it_prevents_revoking_role_user_doesnt_have()
    {
        $response = $this->deleteJson("/api/user-roles/{$this->testUser->id}/roles/{$this->testRole->id}");
        
        $response->assertStatus(409)
                ->assertJson([
                    'success' => false,
                    'message' => 'El usuario no tiene asignado este rol',
                ]);
    }
    
    /** @test */
    public function it_can_assign_direct_permission_to_user()
    {
        $permissionData = [
            'permission_id' => $this->testPermission->id,
        ];
        
        $response = $this->postJson("/api/user-roles/{$this->testUser->id}/permissions", $permissionData);
        
        $response->assertStatus(201)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'user' => [
                            'id',
                            'name',
                            'email',
                        ],
                        'permission' => [
                            'id',
                            'name',
                            'description',
                        ],
                        'assigned_at',
                    ]
                ]);
        
        $this->assertTrue($response->json('success'));
        $this->assertEquals($this->testPermission->id, $response->json('data.permission.id'));
        
        // Verificar que el permiso fue asignado directamente
        $this->testUser->refresh();
        $this->assertTrue($this->testUser->hasDirectPermission($this->testPermission));
    }
    
    /** @test */
    public function it_prevents_assigning_permission_user_already_has()
    {
        // Asignar el permiso primero (vía rol)
        $this->testRole->givePermissionTo($this->testPermission);
        $this->testUser->assignRole($this->testRole);
        
        $permissionData = [
            'permission_id' => $this->testPermission->id,
        ];
        
        $response = $this->postJson("/api/user-roles/{$this->testUser->id}/permissions", $permissionData);
        
        $response->assertStatus(409)
                ->assertJson([
                    'success' => false,
                    'message' => 'El usuario ya tiene este permiso (directo o vía rol)',
                ]);
    }
    
    /** @test */
    public function it_can_revoke_direct_permission_from_user()
    {
        // Asignar permiso directamente
        $this->testUser->givePermissionTo($this->testPermission);
        
        $permissionData = [
            'permission_id' => $this->testPermission->id,
        ];
        
        $response = $this->deleteJson("/api/user-roles/{$this->testUser->id}/permissions", $permissionData);
        
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'user' => [
                            'id',
                            'name',
                            'email',
                        ],
                        'permission' => [
                            'id',
                            'name',
                            'description',
                        ],
                        'revoked_at',
                    ]
                ]);
        
        $this->assertTrue($response->json('success'));
        
        // Verificar que el permiso directo fue revocado
        $this->testUser->refresh();
        $this->assertFalse($this->testUser->hasDirectPermission($this->testPermission));
    }
    
    /** @test */
    public function it_prevents_revoking_permission_not_directly_assigned()
    {
        // Asignar permiso vía rol (no directamente)
        $this->testRole->givePermissionTo($this->testPermission);
        $this->testUser->assignRole($this->testRole);
        
        $permissionData = [
            'permission_id' => $this->testPermission->id,
        ];
        
        $response = $this->deleteJson("/api/user-roles/{$this->testUser->id}/permissions", $permissionData);
        
        $response->assertStatus(409)
                ->assertJson([
                    'success' => false,
                    'message' => 'El usuario no tiene este permiso asignado directamente',
                ]);
    }
    
    /** @test */
    public function it_requires_authentication_for_user_role_management()
    {
        // Desautenticar usuario
        $this->withoutMiddleware();
        
        $response = $this->getJson('/api/user-roles');
        
        $response->assertStatus(401);
    }
    
    /** @test */
    public function it_requires_proper_permissions_for_user_role_management()
    {
        // Crear un usuario sin permisos de gestión de usuarios-roles
        $limitedUser = User::factory()->create();
        $limitedRole = Role::create([
            'name' => 'limited',
            'guard_name' => 'tenant_sanctum',
        ]);
        $limitedUser->assignRole($limitedRole);
        
        Sanctum::actingAs($limitedUser, [], 'tenant_sanctum');
        
        $roleData = [
            'user_id' => $this->testUser->id,
            'role_id' => $this->testRole->id,
        ];
        
        $response = $this->postJson('/api/user-roles', $roleData);
        
        $response->assertStatus(403);
    }
    
    /** @test */
    public function it_clears_cache_when_managing_user_roles()
    {
        // Configurar cache mock para verificar que se limpia
        Cache::shouldReceive('tags')
              ->with(['roles', 'permissions', 'users'])
              ->andReturnSelf()
              ->shouldReceive('flush')
              ->once();
        
        $roleData = [
            'user_id' => $this->testUser->id,
            'role_id' => $this->testRole->id,
        ];
        
        $this->postJson('/api/user-roles', $roleData);
        
        // El mock de Cache verificará que flush() fue llamado
    }
    
    /** @test */
    public function it_handles_pagination_correctly()
    {
        // Crear múltiples usuarios para probar paginación
        User::factory()->count(25)->create();
        
        $response = $this->getJson('/api/user-roles?per_page=10&page=1');
        
        $response->assertStatus(200);
        
        $data = $response->json('data');
        $this->assertLessThanOrEqual(10, count($data['data']));
        $this->assertEquals(1, $data['current_page']);
        $this->assertGreaterThan(25, $data['total']);
    }
    
    /** @test */
    public function it_limits_per_page_parameter()
    {
        $response = $this->getJson('/api/user-roles?per_page=200');
        
        $response->assertStatus(200);
        
        $data = $response->json('data');
        $this->assertLessThanOrEqual(100, count($data['data'])); // Max 100 per page
    }
    
    /** @test */
    public function it_can_filter_users_by_status()
    {
        // Crear usuario inactivo
        $inactiveUser = User::factory()->create(['is_active' => false]);
        
        $response = $this->getJson('/api/user-roles?status=active');
        
        $response->assertStatus(200);
        
        $users = $response->json('data.data');
        foreach ($users as $user) {
            $this->assertTrue($user['is_active']);
        }
    }
    
    /** @test */
    public function it_validates_permission_id_when_assigning_direct_permission()
    {
        $invalidData = [
            'permission_id' => 'invalid',
        ];
        
        $response = $this->postJson("/api/user-roles/{$this->testUser->id}/permissions", $invalidData);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['permission_id']);
    }
    
    /** @test */
    public function it_validates_permission_exists_when_assigning_direct_permission()
    {
        $invalidData = [
            'permission_id' => 999999, // Permiso inexistente
        ];
        
        $response = $this->postJson("/api/user-roles/{$this->testUser->id}/permissions", $invalidData);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['permission_id']);
    }
    
    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }
}