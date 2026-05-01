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

class PermissionApiTest extends TestCase
{
    use RefreshDatabase, WithFaker;
    
    protected $tenancy = true;
    
    private User $user;
    private Permission $testPermission;
    private Role $testRole;
    
    protected function setUp(): void
    {
        parent::setUp();
        
        // Crear usuario de prueba
        $this->user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
        
        // Crear permiso y rol de prueba
        $this->testPermission = Permission::create([
            'name' => 'test-permission',
            'description' => 'Test permission description',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $this->testRole = Role::create([
            'name' => 'test-role',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        // Dar permisos necesarios al usuario
        $adminRole = Role::create([
            'name' => 'admin',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $managePermissionsPermission = Permission::create([
            'name' => 'manage-permissions',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $viewPermissionsPermission = Permission::create([
            'name' => 'view-permissions',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $adminRole->givePermissionTo([$managePermissionsPermission, $viewPermissionsPermission]);
        $this->user->assignRole($adminRole);
        
        // Autenticar usuario con Sanctum
        Sanctum::actingAs($this->user, [], 'tenant_sanctum');
    }
    
    /** @test */
    public function it_can_list_permissions()
    {
        $response = $this->getJson('/api/permissions');
        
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
                                'category',
                                'roles_count',
                                'roles',
                                'created_at',
                                'updated_at',
                            ]
                        ],
                        'current_page',
                        'per_page',
                        'total',
                    ],
                    'meta' => [
                        'categories',
                        'tenant_id',
                    ]
                ]);
        
        $this->assertTrue($response->json('success'));
        $this->assertGreaterThan(0, count($response->json('data.data')));
    }
    
    /** @test */
    public function it_can_list_permissions_with_search_filter()
    {
        $response = $this->getJson('/api/permissions?search=test');
        
        $response->assertStatus(200);
        
        $permissions = $response->json('data.data');
        foreach ($permissions as $permission) {
            $this->assertTrue(
                stripos($permission['name'], 'test') !== false ||
                stripos($permission['description'], 'test') !== false
            );
        }
    }
    
    /** @test */
    public function it_can_filter_permissions_by_category()
    {
        // Crear permisos con categorías específicas
        Permission::create([
            'name' => 'users-create',
            'description' => 'Create users',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        Permission::create([
            'name' => 'products-view',
            'description' => 'View products',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $response = $this->getJson('/api/permissions?category=users');
        
        $response->assertStatus(200);
        
        $permissions = $response->json('data.data');
        foreach ($permissions as $permission) {
            $this->assertTrue(
                str_starts_with($permission['name'], 'users-') ||
                str_starts_with($permission['name'], 'users.')
            );
        }
    }
    
    /** @test */
    public function it_can_create_a_permission()
    {
        $permissionData = [
            'name' => 'new-test-permission',
            'description' => 'A new test permission',
            'guard_name' => 'tenant_sanctum',
            'category' => 'testing',
            'roles' => [$this->testRole->id],
        ];
        
        $response = $this->postJson('/api/permissions', $permissionData);
        
        $response->assertStatus(201)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'id',
                        'name',
                        'description',
                        'guard_name',
                        'category',
                        'roles',
                        'created_at',
                    ]
                ]);
        
        $this->assertTrue($response->json('success'));
        $this->assertEquals('testing-new-test-permission', $response->json('data.name'));
        $this->assertEquals('A new test permission', $response->json('data.description'));
        
        // Verificar en la base de datos
        $this->assertDatabaseHas('permissions', [
            'name' => 'testing-new-test-permission',
            'description' => 'A new test permission',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        // Verificar que el rol fue asignado
        $createdPermission = Permission::where('name', 'testing-new-test-permission')->first();
        $this->assertTrue($this->testRole->hasPermissionTo($createdPermission));
    }
    
    /** @test */
    public function it_formats_permission_name_correctly()
    {
        $permissionData = [
            'name' => 'Some Permission Name!@#',
            'description' => 'Permission with special characters',
            'category' => 'Special Category',
        ];
        
        $response = $this->postJson('/api/permissions', $permissionData);
        
        $response->assertStatus(201);
        
        // Verificar que el nombre fue formateado correctamente
        $this->assertEquals('special-category-some-permission-name', $response->json('data.name'));
    }
    
    /** @test */
    public function it_validates_required_fields_when_creating_permission()
    {
        $response = $this->postJson('/api/permissions', []);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['name']);
    }
    
    /** @test */
    public function it_validates_unique_permission_name_when_creating()
    {
        $permissionData = [
            'name' => $this->testPermission->name,
            'description' => 'Duplicate name permission',
        ];
        
        $response = $this->postJson('/api/permissions', $permissionData);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['name']);
    }
    
    /** @test */
    public function it_can_show_a_specific_permission()
    {
        $response = $this->getJson("/api/permissions/{$this->testPermission->id}");
        
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'id',
                        'name',
                        'description',
                        'guard_name',
                        'category',
                        'roles_count',
                        'roles',
                        'created_at',
                        'updated_at',
                    ]
                ]);
        
        $this->assertTrue($response->json('success'));
        $this->assertEquals($this->testPermission->name, $response->json('data.name'));
    }
    
    /** @test */
    public function it_returns_404_for_non_existent_permission()
    {
        $response = $this->getJson('/api/permissions/999999');
        
        $response->assertStatus(404)
                ->assertJson([
                    'success' => false,
                    'message' => 'Permiso no encontrado',
                ]);
    }
    
    /** @test */
    public function it_can_update_a_permission()
    {
        $updateData = [
            'name' => 'updated-test-permission',
            'description' => 'Updated description',
            'category' => 'updated',
            'roles' => [$this->testRole->id],
        ];
        
        $response = $this->putJson("/api/permissions/{$this->testPermission->id}", $updateData);
        
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'id',
                        'name',
                        'description',
                        'guard_name',
                        'category',
                        'roles',
                        'updated_at',
                    ]
                ]);
        
        $this->assertTrue($response->json('success'));
        $this->assertEquals('updated-updated-test-permission', $response->json('data.name'));
        $this->assertEquals('Updated description', $response->json('data.description'));
        
        // Verificar en la base de datos
        $this->assertDatabaseHas('permissions', [
            'id' => $this->testPermission->id,
            'name' => 'updated-updated-test-permission',
            'description' => 'Updated description',
        ]);
    }
    
    /** @test */
    public function it_prevents_updating_system_permissions()
    {
        $systemPermission = Permission::create([
            'name' => 'super-admin',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $updateData = [
            'name' => 'hacked-super-admin',
            'description' => 'Trying to hack system permission',
        ];
        
        $response = $this->putJson("/api/permissions/{$systemPermission->id}", $updateData);
        
        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'No se puede modificar un permiso del sistema',
                ]);
    }
    
    /** @test */
    public function it_can_delete_a_permission()
    {
        $permissionToDelete = Permission::create([
            'name' => 'deletable-permission',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $response = $this->deleteJson("/api/permissions/{$permissionToDelete->id}");
        
        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Permiso eliminado exitosamente',
                ]);
        
        // Verificar que fue eliminado de la base de datos
        $this->assertDatabaseMissing('permissions', [
            'id' => $permissionToDelete->id,
        ]);
    }
    
    /** @test */
    public function it_prevents_deleting_system_permissions()
    {
        $systemPermission = Permission::create([
            'name' => 'system-admin-access',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $response = $this->deleteJson("/api/permissions/{$systemPermission->id}");
        
        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'No se puede eliminar un permiso del sistema',
                ]);
        
        // Verificar que NO fue eliminado
        $this->assertDatabaseHas('permissions', [
            'id' => $systemPermission->id,
        ]);
    }
    
    /** @test */
    public function it_prevents_deleting_permission_with_assigned_roles()
    {
        // Asignar el permiso al rol de prueba
        $this->testRole->givePermissionTo($this->testPermission);
        
        $response = $this->deleteJson("/api/permissions/{$this->testPermission->id}");
        
        $response->assertStatus(409)
                ->assertJsonFragment([
                    'success' => false,
                ]);
        
        $this->assertStringContainsString('asignado a', $response->json('message'));
        
        // Verificar que NO fue eliminado
        $this->assertDatabaseHas('permissions', [
            'id' => $this->testPermission->id,
        ]);
    }
    
    /** @test */
    public function it_can_list_permissions_by_categories()
    {
        // Crear permisos con diferentes categorías
        Permission::create([
            'name' => 'users-create',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        Permission::create([
            'name' => 'users-update',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        Permission::create([
            'name' => 'products-view',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $response = $this->getJson('/api/permissions/categories');
        
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        '*' => [
                            'name',
                            'display_name',
                            'permissions' => [
                                '*' => [
                                    'id',
                                    'name',
                                    'description',
                                ]
                            ],
                            'count',
                        ]
                    ]
                ]);
        
        $this->assertTrue($response->json('success'));
        
        $categories = $response->json('data');
        $categoryNames = array_column($categories, 'name');
        
        $this->assertContains('users', $categoryNames);
        $this->assertContains('products', $categoryNames);
    }
    
    /** @test */
    public function it_extracts_category_from_permission_name_correctly()
    {
        $testCases = [
            'users-create' => 'users',
            'products.view' => 'products',
            'admin-dashboard' => 'admin',
            'simple_permission' => 'general', // Should default to general
        ];
        
        foreach ($testCases as $permissionName => $expectedCategory) {
            $permission = Permission::create([
                'name' => $permissionName,
                'guard_name' => 'tenant_sanctum',
            ]);
            
            $response = $this->getJson("/api/permissions/{$permission->id}");
            
            if ($expectedCategory === 'general') {
                // Para permisos sin categoría clara, podría ser null o general
                $this->assertTrue(
                    $response->json('data.category') === null ||
                    $response->json('data.category') === 'general'
                );
            } else {
                $this->assertEquals($expectedCategory, $response->json('data.category'));
            }
        }
    }
    
    /** @test */
    public function it_requires_authentication_for_permission_management()
    {
        // Desautenticar usuario
        $this->withoutMiddleware();
        
        $response = $this->getJson('/api/permissions');
        
        $response->assertStatus(401);
    }
    
    /** @test */
    public function it_requires_proper_permissions_for_permission_creation()
    {
        // Crear un usuario sin permisos de gestión de permisos
        $limitedUser = User::factory()->create();
        $limitedRole = Role::create([
            'name' => 'limited',
            'guard_name' => 'tenant_sanctum',
        ]);
        $limitedUser->assignRole($limitedRole);
        
        Sanctum::actingAs($limitedUser, [], 'tenant_sanctum');
        
        $permissionData = [
            'name' => 'unauthorized-permission',
            'description' => 'Should not be created',
        ];
        
        $response = $this->postJson('/api/permissions', $permissionData);
        
        $response->assertStatus(403);
    }
    
    /** @test */
    public function it_clears_cache_when_managing_permissions()
    {
        // Configurar cache mock para verificar que se limpia
        Cache::shouldReceive('tags')
              ->with(['roles', 'permissions'])
              ->andReturnSelf()
              ->shouldReceive('flush')
              ->once();
        
        $permissionData = [
            'name' => 'cache-test-permission',
            'description' => 'Permission for testing cache clearing',
        ];
        
        $this->postJson('/api/permissions', $permissionData);
        
        // El mock de Cache verificará que flush() fue llamado
    }
    
    /** @test */
    public function it_validates_roles_array_when_creating()
    {
        $invalidData = [
            'name' => 'test-permission',
            'description' => 'Test permission',
            'roles' => ['invalid', 'role', 'ids'],
        ];
        
        $response = $this->postJson('/api/permissions', $invalidData);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['roles.0', 'roles.1', 'roles.2']);
    }
    
    /** @test */
    public function it_handles_pagination_correctly()
    {
        // Crear múltiples permisos para probar paginación
        for ($i = 1; $i <= 25; $i++) {
            Permission::create([
                'name' => "test-permission-{$i}",
                'guard_name' => 'tenant_sanctum',
            ]);
        }
        
        $response = $this->getJson('/api/permissions?per_page=10&page=1');
        
        $response->assertStatus(200);
        
        $data = $response->json('data');
        $this->assertLessThanOrEqual(10, count($data['data']));
        $this->assertEquals(1, $data['current_page']);
        $this->assertGreaterThan(25, $data['total']);
    }
    
    /** @test */
    public function it_limits_per_page_parameter()
    {
        $response = $this->getJson('/api/permissions?per_page=200');
        
        $response->assertStatus(200);
        
        $data = $response->json('data');
        $this->assertLessThanOrEqual(100, count($data['data'])); // Max 100 per page
    }
    
    /** @test */
    public function it_can_filter_by_guard_name()
    {
        // Crear permisos con diferentes guards
        Permission::create([
            'name' => 'web-permission',
            'guard_name' => 'web',
        ]);
        
        Permission::create([
            'name' => 'api-permission',
            'guard_name' => 'api',
        ]);
        
        $response = $this->getJson('/api/permissions?guard_name=web');
        
        $response->assertStatus(200);
        
        $permissions = $response->json('data.data');
        foreach ($permissions as $permission) {
            $this->assertEquals('web', $permission['guard_name']);
        }
    }
    
    /** @test */
    public function it_returns_categories_in_meta_data()
    {
        // Crear permisos con categorías
        Permission::create([
            'name' => 'admin-dashboard',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        Permission::create([
            'name' => 'user-profile',
            'guard_name' => 'tenant_sanctum',
        ]);
        
        $response = $this->getJson('/api/permissions');
        
        $response->assertStatus(200);
        
        $meta = $response->json('meta');
        $this->assertArrayHasKey('categories', $meta);
        $this->assertIsArray($meta['categories']);
        $this->assertContains('admin', $meta['categories']);
        $this->assertContains('user', $meta['categories']);
    }
    
    /** @test */
    public function it_validates_category_length()
    {
        $permissionData = [
            'name' => 'test-permission',
            'description' => 'Test permission',
            'category' => str_repeat('a', 101), // 101 characters, exceeds max 100
        ];
        
        $response = $this->postJson('/api/permissions', $permissionData);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['category']);
    }
    
    /** @test */
    public function it_validates_description_length()
    {
        $permissionData = [
            'name' => 'test-permission',
            'description' => str_repeat('a', 501), // 501 characters, exceeds max 500
        ];
        
        $response = $this->postJson('/api/permissions', $permissionData);
        
        $response->assertStatus(422)
                ->assertJsonValidationErrors(['description']);
    }
    
    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }
}