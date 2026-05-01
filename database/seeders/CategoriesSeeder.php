<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Tenant\Category;
use Illuminate\Support\Str;

class CategoriesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = [
            // Categorías principales de productos
            [
                'name' => 'Productos Físicos',
                'slug' => 'productos-fisicos',
                'description' => 'Categoría principal para todos los productos físicos',
                'type' => 'product',
                'is_active' => true,
                'sort_order' => 1,
                'children' => [
                    [
                        'name' => 'Electrónicos',
                        'slug' => 'electronicos',
                        'description' => 'Dispositivos electrónicos y tecnología',
                        'type' => 'product',
                        'is_active' => true,
                        'sort_order' => 1,
                        'children' => [
                            ['name' => 'Computadoras', 'slug' => 'computadoras', 'description' => 'Laptops, desktops y accesorios'],
                            ['name' => 'Celulares', 'slug' => 'celulares', 'description' => 'Teléfonos móviles y accesorios'],
                            ['name' => 'Audio y Video', 'slug' => 'audio-video', 'description' => 'Equipos de sonido y video'],
                            ['name' => 'Componentes', 'slug' => 'componentes', 'description' => 'Componentes electrónicos y repuestos'],
                        ]
                    ],
                    [
                        'name' => 'Hogar y Jardín',
                        'slug' => 'hogar-jardin',
                        'description' => 'Productos para el hogar y jardín',
                        'type' => 'product',
                        'is_active' => true,
                        'sort_order' => 2,
                        'children' => [
                            ['name' => 'Muebles', 'slug' => 'muebles', 'description' => 'Muebles para el hogar y oficina'],
                            ['name' => 'Decoración', 'slug' => 'decoracion', 'description' => 'Artículos decorativos'],
                            ['name' => 'Jardín', 'slug' => 'jardin', 'description' => 'Herramientas y accesorios de jardín'],
                            ['name' => 'Cocina', 'slug' => 'cocina', 'description' => 'Utensilios y electrodomésticos de cocina'],
                        ]
                    ],
                    [
                        'name' => 'Ropa y Accesorios',
                        'slug' => 'ropa-accesorios',
                        'description' => 'Vestimenta y accesorios de moda',
                        'type' => 'product',
                        'is_active' => true,
                        'sort_order' => 3,
                        'children' => [
                            ['name' => 'Ropa Masculina', 'slug' => 'ropa-masculina', 'description' => 'Ropa para hombres'],
                            ['name' => 'Ropa Femenina', 'slug' => 'ropa-femenina', 'description' => 'Ropa para mujeres'],
                            ['name' => 'Calzado', 'slug' => 'calzado', 'description' => 'Zapatos y sandalias'],
                            ['name' => 'Accesorios', 'slug' => 'accesorios', 'description' => 'Bolsos, joyas y accesorios'],
                        ]
                    ],
                    [
                        'name' => 'Salud y Belleza',
                        'slug' => 'salud-belleza',
                        'description' => 'Productos de cuidado personal y salud',
                        'type' => 'product',
                        'is_active' => true,
                        'sort_order' => 4,
                        'children' => [
                            ['name' => 'Cuidado Personal', 'slug' => 'cuidado-personal', 'description' => 'Productos de higiene personal'],
                            ['name' => 'Cosméticos', 'slug' => 'cosmeticos', 'description' => 'Maquillaje y cosméticos'],
                            ['name' => 'Medicamentos', 'slug' => 'medicamentos', 'description' => 'Medicamentos y suplementos'],
                            ['name' => 'Equipos Médicos', 'slug' => 'equipos-medicos', 'description' => 'Equipos y dispositivos médicos'],
                        ]
                    ],
                    [
                        'name' => 'Deportes y Recreación',
                        'slug' => 'deportes-recreacion',
                        'description' => 'Artículos deportivos y de recreación',
                        'type' => 'product',
                        'is_active' => true,
                        'sort_order' => 5,
                        'children' => [
                            ['name' => 'Ejercicio', 'slug' => 'ejercicio', 'description' => 'Equipos de ejercicio y gimnasio'],
                            ['name' => 'Deportes al Aire Libre', 'slug' => 'deportes-aire-libre', 'description' => 'Equipos para deportes externos'],
                            ['name' => 'Juegos y Juguetes', 'slug' => 'juegos-juguetes', 'description' => 'Juegos de mesa y juguetes'],
                        ]
                    ],
                    [
                        'name' => 'Automotriz',
                        'slug' => 'automotriz',
                        'description' => 'Repuestos y accesorios para vehículos',
                        'type' => 'product',
                        'is_active' => true,
                        'sort_order' => 6,
                        'children' => [
                            ['name' => 'Repuestos', 'slug' => 'repuestos', 'description' => 'Repuestos para vehículos'],
                            ['name' => 'Accesorios', 'slug' => 'accesorios-auto', 'description' => 'Accesorios automotrices'],
                            ['name' => 'Herramientas', 'slug' => 'herramientas-auto', 'description' => 'Herramientas para automóviles'],
                        ]
                    ],
                ]
            ],
            
            // Categorías de servicios
            [
                'name' => 'Servicios',
                'slug' => 'servicios',
                'description' => 'Categoría principal para servicios',
                'type' => 'service',
                'is_active' => true,
                'sort_order' => 2,
                'children' => [
                    [
                        'name' => 'Servicios Profesionales',
                        'slug' => 'servicios-profesionales',
                        'description' => 'Servicios profesionales especializados',
                        'type' => 'service',
                        'is_active' => true,
                        'sort_order' => 1,
                        'children' => [
                            ['name' => 'Consultoría', 'slug' => 'consultoria', 'description' => 'Servicios de consultoría'],
                            ['name' => 'Contabilidad', 'slug' => 'contabilidad', 'description' => 'Servicios contables y fiscales'],
                            ['name' => 'Legal', 'slug' => 'legal', 'description' => 'Servicios legales y jurídicos'],
                            ['name' => 'Marketing', 'slug' => 'marketing', 'description' => 'Servicios de marketing y publicidad'],
                        ]
                    ],
                    [
                        'name' => 'Servicios Técnicos',
                        'slug' => 'servicios-tecnicos',
                        'description' => 'Servicios técnicos especializados',
                        'type' => 'service',
                        'is_active' => true,
                        'sort_order' => 2,
                        'children' => [
                            ['name' => 'Reparaciones', 'slug' => 'reparaciones', 'description' => 'Servicios de reparación'],
                            ['name' => 'Instalaciones', 'slug' => 'instalaciones', 'description' => 'Servicios de instalación'],
                            ['name' => 'Mantenimiento', 'slug' => 'mantenimiento', 'description' => 'Servicios de mantenimiento'],
                            ['name' => 'Soporte Técnico', 'slug' => 'soporte-tecnico', 'description' => 'Soporte y asistencia técnica'],
                        ]
                    ],
                ]
            ],
            
            // Categorías de materias primas
            [
                'name' => 'Materias Primas',
                'slug' => 'materias-primas',
                'description' => 'Materias primas y materiales de producción',
                'type' => 'raw_material',
                'is_active' => true,
                'sort_order' => 3,
                'children' => [
                    [
                        'name' => 'Metales',
                        'slug' => 'metales',
                        'description' => 'Metales y aleaciones',
                        'type' => 'raw_material',
                        'is_active' => true,
                        'sort_order' => 1,
                        'children' => [
                            ['name' => 'Acero', 'slug' => 'acero', 'description' => 'Productos de acero'],
                            ['name' => 'Aluminio', 'slug' => 'aluminio', 'description' => 'Productos de aluminio'],
                            ['name' => 'Cobre', 'slug' => 'cobre', 'description' => 'Productos de cobre'],
                        ]
                    ],
                    [
                        'name' => 'Químicos',
                        'slug' => 'quimicos',
                        'description' => 'Productos químicos e industriales',
                        'type' => 'raw_material',
                        'is_active' => true,
                        'sort_order' => 2,
                        'children' => [
                            ['name' => 'Ácidos', 'slug' => 'acidos', 'description' => 'Ácidos industriales'],
                            ['name' => 'Solventes', 'slug' => 'solventes', 'description' => 'Solventes y diluyentes'],
                            ['name' => 'Pinturas', 'slug' => 'pinturas', 'description' => 'Pinturas y recubrimientos'],
                        ]
                    ],
                    [
                        'name' => 'Textiles',
                        'slug' => 'textiles',
                        'description' => 'Materiales textiles',
                        'type' => 'raw_material',
                        'is_active' => true,
                        'sort_order' => 3,
                        'children' => [
                            ['name' => 'Algodón', 'slug' => 'algodon', 'description' => 'Productos de algodón'],
                            ['name' => 'Poliéster', 'slug' => 'poliester', 'description' => 'Productos de poliéster'],
                            ['name' => 'Lana', 'slug' => 'lana', 'description' => 'Productos de lana'],
                        ]
                    ],
                ]
            ],
            
            // Categorías de productos digitales
            [
                'name' => 'Productos Digitales',
                'slug' => 'productos-digitales',
                'description' => 'Software, licencias y productos digitales',
                'type' => 'digital',
                'is_active' => true,
                'sort_order' => 4,
                'children' => [
                    [
                        'name' => 'Software',
                        'slug' => 'software',
                        'description' => 'Programas y aplicaciones de software',
                        'type' => 'digital',
                        'is_active' => true,
                        'sort_order' => 1,
                        'children' => [
                            ['name' => 'Licencias', 'slug' => 'licencias', 'description' => 'Licencias de software'],
                            ['name' => 'Aplicaciones', 'slug' => 'aplicaciones', 'description' => 'Aplicaciones móviles y web'],
                            ['name' => 'Sistemas', 'slug' => 'sistemas', 'description' => 'Sistemas empresariales'],
                        ]
                    ],
                    [
                        'name' => 'Contenido Digital',
                        'slug' => 'contenido-digital',
                        'description' => 'Contenido digital y multimedia',
                        'type' => 'digital',
                        'is_active' => true,
                        'sort_order' => 2,
                        'children' => [
                            ['name' => 'Música', 'slug' => 'musica', 'description' => 'Archivos de audio y música'],
                            ['name' => 'Video', 'slug' => 'video', 'description' => 'Videos y contenido audiovisual'],
                            ['name' => 'Imágenes', 'slug' => 'imagenes', 'description' => 'Fotografías e imágenes digitales'],
                        ]
                    ],
                ]
            ]
        ];

        $this->createCategoriesRecursively($categories);
    }

    /**
     * Create categories recursively
     */
    private function createCategoriesRecursively(array $categories, $parentId = null, $level = 0): void
    {
        foreach ($categories as $categoryData) {
            $children = $categoryData['children'] ?? [];
            unset($categoryData['children']);

            $category = Category::create([
                'uuid' => Str::uuid(),
                'parent_id' => $parentId,
                'level' => $level,
                'name' => $categoryData['name'],
                'slug' => $categoryData['slug'],
                'description' => $categoryData['description'] ?? null,
                'type' => $categoryData['type'] ?? 'product',
                'is_active' => $categoryData['is_active'] ?? true,
                'sort_order' => $categoryData['sort_order'] ?? 0,
                'image' => $categoryData['image'] ?? null,
                'color' => $categoryData['color'] ?? null,
                'icon' => $categoryData['icon'] ?? null,
                'seo_title' => $categoryData['seo_title'] ?? $categoryData['name'],
                'seo_description' => $categoryData['seo_description'] ?? $categoryData['description'] ?? null,
                'show_on_homepage' => $categoryData['show_on_homepage'] ?? false,
                'is_featured' => $categoryData['is_featured'] ?? false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Create children recursively
            if (!empty($children)) {
                $this->createCategoriesRecursively($children, $category->id, $level + 1);
            }
        }
    }
}