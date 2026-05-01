# ANÁLISIS DE BASE DE DATOS ERP LEGACY

## RESUMEN
Análisis del esquema de base de datos del ERP legacy ubicado en `/Users/richardortiz/workspace/erp_diciembre_2022/erp.sql`

---

## ESTRUCTURA IDENTIFICADA

### 📊 **MÓDULO POS/CAJA**
- `ventas` - Transacciones de venta principales
- `ventasDetalle` - Detalle de items vendidos  
- `caja` / `cajaChica` - Movimientos de caja
- `cierresCaja` - Cierres diarios de caja
- `fondoCaja` - Fondos iniciales de caja
- `facturas` / `facturacion` - Facturación y documentos
- `cotizaciones` / `pedidos` - Cotizaciones y pedidos
- `inventarios` - Control de stock y existencias

### 📚 **MÓDULO CONTABILIDAD**  
- `contabilidad` - Asientos contables principales
- `nomenclatura` - Plan de cuentas contable
- `partidas` / `partidasDetalle` - Partidas contables
- `tipoOperacionPartida` - Tipos de operaciones contables
- `formatos` / `formatosDetalle` - Formatos de asientos
- `cierresContables` - Cierres de períodos contables
- `centrosCosto` - Centros de costo

### 👥 **GESTIÓN MULTI-EMPRESA**
- `empresas` - Datos de empresas/tenants
- `sucursales` - Sucursales por empresa  
- `usuarios` - Usuarios del sistema
- `roles` - Roles y permisos
- `instancias` - Configuración multi-tenant

### 📦 **INVENTARIOS & PRODUCTOS**
- `productos` - Catálogo de productos
- `productosComponentes` - BOM (Bill of Materials)
- `bodegas` - Almacenes/bodegas
- `ajustes` / `ajustesDetalle` - Ajustes de inventario
- `compras` / `comprasDetalle` - Proceso de compras

### 💰 **MÓDULO FINANCIERO**
- `bancos` / `cuentasBancarias` - Gestión bancaria
- `cheques` / `depositos` - Instrumentos bancarios
- `cxc` / `cxp` - Cuentas por cobrar/pagar
- `vales` - Vales y créditos

### 👤 **CLIENTES & PROVEEDORES**
- `clientes` - Registro de clientes
- `clasificacionClientes` - Segmentación 
- `proveedores` - Registro de proveedores
- `vendedores` - Fuerza de ventas

---

## ANÁLISIS TÉCNICO

### 🔴 **PROBLEMAS IDENTIFICADOS**
1. **Código Legacy**: Uso de extensiones `mysql_*` deprecadas
2. **Acoplamiento**: Dependencias directas entre módulos  
3. **Multi-tenancy Básico**: Control por sesión `$_SESSION['dbProject']`
4. **Falta de Constraints**: Pocas foreign keys definidas
5. **Nomenclatura Inconsistente**: Mezcla de español/inglés

### 🟡 **OPORTUNIDADES DE MEJORA**
1. **Normalización**: Algunas tablas requieren normalización
2. **Indexes**: Faltan índices para optimización de queries
3. **Timestamps**: Inconsistencia en campos created_at/updated_at
4. **Soft Deletes**: No implementados donde serían útiles

---

## PLAN DE MIGRACIÓN

### FASE 1: TABLAS CENTRALES (Multi-tenant)
- `tenants` (nueva) - Gestión de inquilinos
- `domains` (nueva) - Dominios por tenant  
- `users` - Usuarios globales y por tenant
- `roles` / `permissions` - Sistema de permisos

### FASE 2: MÓDULO POS
- `pos_sales` - Ventas (ventas)  
- `pos_sales_items` - Items vendidos (ventasDetalle)
- `pos_cash_registers` - Cajas (fondoCaja + cierresCaja)
- `pos_inventory` - Inventario tiempo real

### FASE 3: MÓDULO CONTABILIDAD
- `acc_chart_accounts` - Plan de cuentas (nomenclatura)
- `acc_journal_entries` - Asientos contables (partidas)
- `acc_journal_entry_lines` - Líneas de asiento (partidasDetalle) 
- `acc_periods` - Períodos contables

### FASE 4: DATOS MAESTROS
- `companies` - Empresas (empresas)
- `branches` - Sucursales (sucursales)
- `products` - Productos master
- `customers` - Clientes
- `suppliers` - Proveedores

---

## PRÓXIMOS PASOS

1. ✅ **Completado**: Análisis inicial del esquema
2. 🔄 **En Curso**: Creación de migrations Laravel
3. ⏳ **Pendiente**: Mapeo de relaciones entre tablas
4. ⏳ **Pendiente**: Identificación de datos críticos para migración
5. ⏳ **Pendiente**: Plan de ETL (Extract-Transform-Load)

---

## NOTAS TÉCNICAS

- **Motor**: MySQL con MyISAM (migrar a InnoDB)
- **Charset**: Mixto (estandarizar utf8mb4)
- **Foreign Keys**: Mínimas (implementar con migrations)
- **Triggers**: No identificados (revisar lógica en PHP)

---

*Análisis generado el: ${new Date().toISOString()}*
*Por: Laravel Migration Team*