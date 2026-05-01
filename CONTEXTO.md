# ERP SaaS 2025 — Contexto del Proyecto

## ¿Qué es esto?

ERP multi-tenancy SaaS en Laravel 12, pensado para ser un **producto vendible a cualquier tipo de negocio** (no solo ferreterías). El primer cliente real es **Ferretería El Cortijo** (Guatemala), que actualmente opera con un ERP legacy PHP 5.6.

El objetivo es reemplazar ese legacy con este producto moderno, y luego venderlo a otros clientes como SaaS.

---

## Proyectos relacionados

| Proyecto | Path | Repo | Descripción |
|---|---|---|---|
| ERP Legacy (Cortijo) | `/Users/richardortiz/workspace/erp_diciembre_2022/Actualizaciones_2023_erp/cortijo/erp/` | `github.com/rortizs/cortijo` | PHP 5.6, MySQL, jQuery. En producción en `elcortijo.digicom.com.gt` (Linode 45.79.3.109) |
| **ERP SaaS (este repo)** | `/Users/richardortiz/workspace/Backend/erp-2025/` | pendiente | Laravel 12, multi-tenancy, este archivo |

El legacy es la **referencia de negocio** — toda la lógica de FEL, inventarios, caja, bancos, CXC está ahí funcionando. Este proyecto es la migración limpia.

---

## Stack Técnico

```
Laravel 12
├── stancl/tenancy         — multi-tenancy DB separada por tenant
├── filament/filament      — panel admin
├── laravel/sanctum        — auth API (tokens)
├── spatie/laravel-permission — roles y permisos
└── darkaonline/l5-swagger — documentación API
```

**Modelo de tenancy**: base de datos separada por tenant (NO shared con tenant_id). Cada empresa tiene su propia DB. Esto es requerido por regulación guatemalteca (aislamiento de datos fiscales FEL/SAT).

---

## Arquitectura Multi-tenancy

```
subdominio/header → identifica tenant → conecta a su DB → ejecuta request

cortijo.tuapp.com  → tenant: cortijo  → DB: erp_cortijo  → ...
farmacia.tuapp.com → tenant: farmacia → DB: erp_farmacia → ...
```

### Bases de datos
- **Central (landlord)**: `tenants`, `domains`, `companies`, `users` globales
- **Por tenant**: toda la data del negocio (productos, ventas, clientes, etc.)

---

## Estado actual del proyecto

### ✅ Listo y bien implementado

- Multi-tenancy base (`stancl/tenancy` configurado)
- Auth: Sanctum + Spatie Permission (roles/permisos)
- Modelos con relaciones: `Product`, `Customer`, `Supplier`, `Purchase`, `Invoice`, `InventoryMovement`, `Branch`, `Company`
- Migrations tenant: `products`, `customers`, `suppliers`, `purchases`, `purchase_details`, `invoices`, `inventory_movements`, `categories`, `chart_accounts`, `departments`, `positions`, `modules`, `tenant_modules`
- `PurchaseController` — implementación completa como referencia
- `GuatemalanChartAccountsSeeder` — plan de cuentas Guatemala listo
- Campos FEL en `Invoice`: `fel_uuid`, `fel_series`, `fel_number`, `fel_xml`, `fel_authorized_at`

### 🔴 Gaps críticos (pendiente)

**1. Migrations duplicadas — RESOLVER PRIMERO**
Existen migrations conflictivas en `database/migrations/` (raíz, fechadas 2024-01-15):
- `2024_01_15_000001_create_users_table.php`
- `2024_01_15_000002_create_customers_table.php`
- `2024_01_15_000003_create_suppliers_table.php`
- `2024_01_15_000004_create_products_table.php`
- `2024_01_15_000010_create_inventory_movements_table.php`
- `2024_01_15_000011_create_purchases_table.php`
- `2024_01_15_000012_create_purchase_details_table.php`
- `2024_01_15_000013_create_invoices_table.php`

Las correctas están en `database/migrations/tenant/`. Las de 2024 son artefactos de una primera iteración — **eliminar antes de `php artisan migrate`**.

**2. FelService — NO EXISTE**
Los campos FEL están en el modelo `Invoice`, pero no hay servicio que consuma la API de INFILE.
- Credenciales en la DB del tenant: `usuarioAPI`, `llaveAPI` (igual que en el legacy)
- El legacy PHP tiene toda la lógica en `models/caja.php` (buscar `autorizacionFEL`)
- Endpoint INFILE: sistema FEL Guatemala (NIT certificador: 1252133-7)
- Las ventas van a una queue job (async) — no síncrono como en el legacy

**3. InvoiceController — NO EXISTE**
El corazón del ERP (facturación/ventas) no tiene controller.
Referencia: `PurchaseController` como modelo de implementación.

**4. POS (Punto de Venta) — Solo closures vacíos**
Las rutas POS en `routes/tenant.php` retornan JSON hardcodeado.

**5. Git — NO INICIALIZADO**
El proyecto no tiene git. Inicializar y subir a GitHub bajo `rortizs`.

---

## Regla de workflow Git (SIEMPRE)

> Nunca commits directos a main. Todo cambio = feature branch → PR → merge.

```bash
git checkout -b feature/nombre-descriptivo
# trabajar...
git push origin feature/nombre-descriptivo
gh pr create --title "..." --body "..."
# merge vía PR
```

---

## Módulos del Legacy a Migrar

Referencia de lo que existe en el ERP legacy que debe existir en este:

| Módulo | Controller legacy | Prioridad |
|---|---|---|
| Autenticación | `login.php` | ✅ Hecho |
| Inventarios | `inventariosController.php` | 🔴 Alta |
| Caja / POS | `cajaController.php` | 🔴 Alta |
| FEL / Facturación | `cajaController.php` + INFILE | 🔴 Alta |
| Compras | (en cajaController) | ✅ Hecho (PurchaseController) |
| Bancos | `bancosController.php` | 🟡 Media |
| Contabilidad | `contabilidadController.php` | 🟡 Media |
| Cuentas por cobrar | varios | 🟡 Media |
| Configuraciones | `adminController.php` | 🟡 Media |
| Reportes | `reportesController.php` | 🟡 Media |
| Planilla / RRHH | `planillaController.php` | 🟢 Baja |

---

## Contexto FEL Guatemala

- **Regulación**: SAT Acuerdo Directorio 13-2018
- **Certificador**: INFILE (NIT 1252133-7)
- **Credenciales**: `usuarioAPI` + `llaveAPI` por empresa (en tabla `companies` del tenant)
- **Flujo**: venta → generar XML → POST a INFILE → recibir UUID → guardar en factura
- **Control DTEs**: tabla `control_dte` en legacy — llevar a tenant DB en Laravel
- **Bug crítico en legacy**: si INFILE falla, la venta se pierde (no hay contingencia)
- **En Laravel**: implementar como Queue Job con retry + tabla de contingencia

---

## Archivos clave

```
erp-2025/
├── app/
│   ├── Models/
│   │   ├── Tenant/Invoice.php          ← campos FEL ya definidos
│   │   ├── Tenant/Product.php
│   │   └── Tenant.php                  ← modelo central de tenancy
│   ├── Http/Controllers/Tenant/
│   │   └── PurchaseController.php      ← referencia de implementación
│   └── Services/                       ← aquí va FelService (crear)
├── database/
│   ├── migrations/tenant/              ← migrations CORRECTAS
│   ├── migrations/          ← migrations DUPLICADAS a eliminar (2024-01-15)
│   └── seeders/
│       └── GuatemalanChartAccountsSeeder.php
├── routes/
│   └── tenant.php                      ← rutas del tenant (POS e Invoice aquí)
├── config/
│   └── tenancy.php                     ← configuración stancl/tenancy
└── CONTEXTO.md                         ← este archivo
```

---

## Próximos pasos (orden sugerido)

1. **Inicializar git** — `command git init` + subir a GitHub `rortizs/erp-saas`
2. **Limpiar migrations duplicadas** — eliminar los 8 archivos de 2024 en raíz
3. **Verificar que el proyecto corra** — `.env` + `composer install` + `migrate`
4. **InvoiceController** — implementar basado en `PurchaseController` como modelo
5. **FelService** — cliente HTTP a INFILE (lógica en legacy: `erp/models/caja.php`)
6. **PosController** — reemplazar closures con controller real
7. **Queue Jobs para FEL** — async + retry + contingencia

---

*Última actualización: 2026-05-01*
*Generado desde sesión de análisis comparativo con ERP legacy Cortijo*
