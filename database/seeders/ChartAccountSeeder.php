<?php

namespace Database\Seeders;

use App\Models\Tenant\ChartAccount;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ChartAccountSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Plan de cuentas básico según NIIF
        
        // 1. ACTIVOS
        $activosPadre = ChartAccount::create([
            'code' => '1',
            'name' => 'ACTIVOS',
            'description' => 'Recursos controlados por la entidad como resultado de eventos pasados',
            'type' => ChartAccount::TYPE_ASSET,
            'level' => 1,
            'parent_id' => null,
            'is_active' => true,
        ]);

        // 1.1 ACTIVO CORRIENTE
        $activoCorriente = ChartAccount::create([
            'code' => '11',
            'name' => 'ACTIVO CORRIENTE',
            'description' => 'Activos que se espera realizar en el curso normal de las operaciones',
            'type' => ChartAccount::TYPE_ASSET,
            'level' => 2,
            'parent_id' => $activosPadre->id,
            'is_active' => true,
        ]);

        // Efectivo y equivalentes
        $efectivo = ChartAccount::create([
            'code' => '1101',
            'name' => 'EFECTIVO Y EQUIVALENTES DE EFECTIVO',
            'description' => 'Dinero en efectivo y depósitos bancarios',
            'type' => ChartAccount::TYPE_ASSET,
            'level' => 3,
            'parent_id' => $activoCorriente->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '110101',
            'name' => 'Caja',
            'description' => 'Efectivo disponible en caja',
            'type' => ChartAccount::TYPE_ASSET,
            'level' => 4,
            'parent_id' => $efectivo->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '110102',
            'name' => 'Bancos',
            'description' => 'Depósitos en bancos',
            'type' => ChartAccount::TYPE_ASSET,
            'level' => 4,
            'parent_id' => $efectivo->id,
            'is_active' => true,
        ]);

        // Cuentas por cobrar
        $cuentasCobrar = ChartAccount::create([
            'code' => '1102',
            'name' => 'CUENTAS POR COBRAR',
            'description' => 'Derechos de cobro a corto plazo',
            'type' => ChartAccount::TYPE_ASSET,
            'level' => 3,
            'parent_id' => $activoCorriente->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '110201',
            'name' => 'Clientes',
            'description' => 'Cuentas por cobrar de clientes',
            'type' => ChartAccount::TYPE_ASSET,
            'level' => 4,
            'parent_id' => $cuentasCobrar->id,
            'is_active' => true,
        ]);

        // Inventarios
        ChartAccount::create([
            'code' => '1103',
            'name' => 'INVENTARIOS',
            'description' => 'Mercaderías y productos para la venta',
            'type' => ChartAccount::TYPE_ASSET,
            'level' => 3,
            'parent_id' => $activoCorriente->id,
            'is_active' => true,
        ]);

        // 1.2 ACTIVO NO CORRIENTE
        $activoNoCorriente = ChartAccount::create([
            'code' => '12',
            'name' => 'ACTIVO NO CORRIENTE',
            'description' => 'Activos que no se espera realizar en el corto plazo',
            'type' => ChartAccount::TYPE_ASSET,
            'level' => 2,
            'parent_id' => $activosPadre->id,
            'is_active' => true,
        ]);

        // Propiedades, planta y equipo
        $ppe = ChartAccount::create([
            'code' => '1201',
            'name' => 'PROPIEDADES, PLANTA Y EQUIPO',
            'description' => 'Activos tangibles mantenidos para uso',
            'type' => ChartAccount::TYPE_ASSET,
            'level' => 3,
            'parent_id' => $activoNoCorriente->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '120101',
            'name' => 'Terrenos',
            'description' => 'Terrenos propios',
            'type' => ChartAccount::TYPE_ASSET,
            'level' => 4,
            'parent_id' => $ppe->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '120102',
            'name' => 'Edificios',
            'description' => 'Construcciones e inmuebles',
            'type' => ChartAccount::TYPE_ASSET,
            'level' => 4,
            'parent_id' => $ppe->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '120103',
            'name' => 'Maquinaria y Equipo',
            'description' => 'Equipos utilizados en la producción',
            'type' => ChartAccount::TYPE_ASSET,
            'level' => 4,
            'parent_id' => $ppe->id,
            'is_active' => true,
        ]);

        // 2. PASIVOS
        $pasivosPadre = ChartAccount::create([
            'code' => '2',
            'name' => 'PASIVOS',
            'description' => 'Obligaciones presentes derivadas de eventos pasados',
            'type' => ChartAccount::TYPE_LIABILITY,
            'level' => 1,
            'parent_id' => null,
            'is_active' => true,
        ]);

        // 2.1 PASIVO CORRIENTE
        $pasivoCorriente = ChartAccount::create([
            'code' => '21',
            'name' => 'PASIVO CORRIENTE',
            'description' => 'Obligaciones que se espera liquidar en el corto plazo',
            'type' => ChartAccount::TYPE_LIABILITY,
            'level' => 2,
            'parent_id' => $pasivosPadre->id,
            'is_active' => true,
        ]);

        // Cuentas por pagar
        $cuentasPagar = ChartAccount::create([
            'code' => '2101',
            'name' => 'CUENTAS POR PAGAR',
            'description' => 'Obligaciones de pago a corto plazo',
            'type' => ChartAccount::TYPE_LIABILITY,
            'level' => 3,
            'parent_id' => $pasivoCorriente->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '210101',
            'name' => 'Proveedores',
            'description' => 'Cuentas por pagar a proveedores',
            'type' => ChartAccount::TYPE_LIABILITY,
            'level' => 4,
            'parent_id' => $cuentasPagar->id,
            'is_active' => true,
        ]);

        // Obligaciones laborales
        $obligacionesLaborales = ChartAccount::create([
            'code' => '2102',
            'name' => 'OBLIGACIONES LABORALES',
            'description' => 'Obligaciones con empleados',
            'type' => ChartAccount::TYPE_LIABILITY,
            'level' => 3,
            'parent_id' => $pasivoCorriente->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '210201',
            'name' => 'Salarios por Pagar',
            'description' => 'Remuneraciones pendientes de pago',
            'type' => ChartAccount::TYPE_LIABILITY,
            'level' => 4,
            'parent_id' => $obligacionesLaborales->id,
            'is_active' => true,
        ]);

        // 3. PATRIMONIO
        $patrimonioPadre = ChartAccount::create([
            'code' => '3',
            'name' => 'PATRIMONIO',
            'description' => 'Participación residual en los activos después de deducir los pasivos',
            'type' => ChartAccount::TYPE_EQUITY,
            'level' => 1,
            'parent_id' => null,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '3101',
            'name' => 'CAPITAL SOCIAL',
            'description' => 'Aporte de los socios',
            'type' => ChartAccount::TYPE_EQUITY,
            'level' => 2,
            'parent_id' => $patrimonioPadre->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '3102',
            'name' => 'UTILIDADES RETENIDAS',
            'description' => 'Ganancias acumuladas de ejercicios anteriores',
            'type' => ChartAccount::TYPE_EQUITY,
            'level' => 2,
            'parent_id' => $patrimonioPadre->id,
            'is_active' => true,
        ]);

        // 4. INGRESOS
        $ingresosPadre = ChartAccount::create([
            'code' => '4',
            'name' => 'INGRESOS',
            'description' => 'Incrementos en los beneficios económicos',
            'type' => ChartAccount::TYPE_REVENUE,
            'level' => 1,
            'parent_id' => null,
            'is_active' => true,
        ]);

        // Ingresos operacionales
        $ingresosOperacionales = ChartAccount::create([
            'code' => '41',
            'name' => 'INGRESOS OPERACIONALES',
            'description' => 'Ingresos de la actividad principal',
            'type' => ChartAccount::TYPE_REVENUE,
            'level' => 2,
            'parent_id' => $ingresosPadre->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '4101',
            'name' => 'VENTAS',
            'description' => 'Ingresos por ventas de mercaderías',
            'type' => ChartAccount::TYPE_REVENUE,
            'level' => 3,
            'parent_id' => $ingresosOperacionales->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '4102',
            'name' => 'PRESTACION DE SERVICIOS',
            'description' => 'Ingresos por servicios prestados',
            'type' => ChartAccount::TYPE_REVENUE,
            'level' => 3,
            'parent_id' => $ingresosOperacionales->id,
            'is_active' => true,
        ]);

        // 5. GASTOS
        $gastosPadre = ChartAccount::create([
            'code' => '5',
            'name' => 'GASTOS',
            'description' => 'Decrementos en los beneficios económicos',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 1,
            'parent_id' => null,
            'is_active' => true,
        ]);

        // Gastos operacionales
        $gastosOperacionales = ChartAccount::create([
            'code' => '51',
            'name' => 'GASTOS OPERACIONALES',
            'description' => 'Gastos de la actividad principal',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 2,
            'parent_id' => $gastosPadre->id,
            'is_active' => true,
        ]);

        // Gastos de administración
        $gastosAdmin = ChartAccount::create([
            'code' => '5101',
            'name' => 'GASTOS DE ADMINISTRACIÓN',
            'description' => 'Gastos necesarios para la administración',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 3,
            'parent_id' => $gastosOperacionales->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '510101',
            'name' => 'Sueldos y Salarios',
            'description' => 'Remuneraciones al personal administrativo',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 4,
            'parent_id' => $gastosAdmin->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '510102',
            'name' => 'Servicios Públicos',
            'description' => 'Electricidad, agua, teléfono',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 4,
            'parent_id' => $gastosAdmin->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '510103',
            'name' => 'Arrendamientos',
            'description' => 'Alquileres de oficinas y equipos',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 4,
            'parent_id' => $gastosAdmin->id,
            'is_active' => true,
        ]);

        // Gastos de ventas
        $gastosVentas = ChartAccount::create([
            'code' => '5102',
            'name' => 'GASTOS DE VENTAS',
            'description' => 'Gastos relacionados con la comercialización',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 3,
            'parent_id' => $gastosOperacionales->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '510201',
            'name' => 'Publicidad y Marketing',
            'description' => 'Gastos en promoción y publicidad',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 4,
            'parent_id' => $gastosVentas->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '510202',
            'name' => 'Comisiones de Ventas',
            'description' => 'Comisiones pagadas al equipo de ventas',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 4,
            'parent_id' => $gastosVentas->id,
            'is_active' => true,
        ]);

        // 6. COSTOS
        $costosPadre = ChartAccount::create([
            'code' => '6',
            'name' => 'COSTOS',
            'description' => 'Costos directamente relacionados con la producción',
            'type' => ChartAccount::TYPE_COST,
            'level' => 1,
            'parent_id' => null,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '6101',
            'name' => 'COSTO DE VENTAS',
            'description' => 'Costo de los productos vendidos',
            'type' => ChartAccount::TYPE_COST,
            'level' => 2,
            'parent_id' => $costosPadre->id,
            'is_active' => true,
        ]);

        // ===============================================
        // CUENTAS ESPECÍFICAS PARA IMPUESTO AL COMBUSTIBLE
        // ===============================================

        // ACTIVOS - Impuestos Pagados por Adelantado
        $impuestosPrepagados = ChartAccount::create([
            'code' => '1104',
            'name' => 'IMPUESTOS PAGADOS POR ADELANTADO',
            'description' => 'Impuestos pagados que se recuperarán en ejercicios futuros',
            'type' => ChartAccount::TYPE_ASSET,
            'level' => 3,
            'parent_id' => $activoCorriente->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '110401',
            'name' => 'Impuesto al Combustible por Recuperar',
            'description' => 'Impuesto específico al combustible pagado pendiente de recuperación',
            'type' => ChartAccount::TYPE_ASSET,
            'level' => 4,
            'parent_id' => $impuestosPrepagados->id,
            'is_active' => true,
            'settings' => [
                'es_cuenta_impuesto' => true,
                'tipo_impuesto' => 'combustible',
                'tasa_impuesto' => null, // Se configura según legislación local
                'codigo_sat' => null, // Código del SAT si aplica
            ]
        ]);

        ChartAccount::create([
            'code' => '110402',
            'name' => 'IVA Combustible por Recuperar',
            'description' => 'IVA del combustible pendiente de acreditación',
            'type' => ChartAccount::TYPE_ASSET,
            'level' => 4,
            'parent_id' => $impuestosPrepagados->id,
            'is_active' => true,
            'settings' => [
                'es_cuenta_impuesto' => true,
                'tipo_impuesto' => 'iva_combustible',
                'tasa_impuesto' => 12.0, // Ejemplo: 12% IVA
                'codigo_sat' => null,
            ]
        ]);

        // PASIVOS - Impuestos por Pagar
        $impuestosPorPagar = ChartAccount::create([
            'code' => '2103',
            'name' => 'IMPUESTOS POR PAGAR',
            'description' => 'Obligaciones tributarias pendientes',
            'type' => ChartAccount::TYPE_LIABILITY,
            'level' => 3,
            'parent_id' => $pasivoCorriente->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '210301',
            'name' => 'Impuesto al Combustible por Pagar',
            'description' => 'Impuesto específico al combustible por pagar al fisco',
            'type' => ChartAccount::TYPE_LIABILITY,
            'level' => 4,
            'parent_id' => $impuestosPorPagar->id,
            'is_active' => true,
            'settings' => [
                'es_cuenta_impuesto' => true,
                'tipo_impuesto' => 'combustible',
                'periodicidad_declaracion' => 'mensual',
            ]
        ]);

        ChartAccount::create([
            'code' => '210302',
            'name' => 'IVA por Pagar',
            'description' => 'Impuesto al Valor Agregado por pagar',
            'type' => ChartAccount::TYPE_LIABILITY,
            'level' => 4,
            'parent_id' => $impuestosPorPagar->id,
            'is_active' => true,
            'settings' => [
                'es_cuenta_impuesto' => true,
                'tipo_impuesto' => 'iva',
                'periodicidad_declaracion' => 'mensual',
            ]
        ]);

        // GASTOS - Gastos por Combustible
        $gastosTransporte = ChartAccount::create([
            'code' => '5103',
            'name' => 'GASTOS DE TRANSPORTE',
            'description' => 'Gastos relacionados con transporte y movilización',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 3,
            'parent_id' => $gastosOperacionales->id,
            'is_active' => true,
        ]);

        $combustibles = ChartAccount::create([
            'code' => '510301',
            'name' => 'COMBUSTIBLES Y LUBRICANTES',
            'description' => 'Gastos en combustibles y lubricantes para vehículos',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 4,
            'parent_id' => $gastosTransporte->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '51030101',
            'name' => 'Gasolina',
            'description' => 'Compra de gasolina para vehículos',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 5,
            'parent_id' => $combustibles->id,
            'is_active' => true,
            'settings' => [
                'aplica_impuesto_combustible' => true,
                'tipo_combustible' => 'gasolina',
                'unidad_medida' => 'galones',
            ]
        ]);

        ChartAccount::create([
            'code' => '51030102',
            'name' => 'Diésel',
            'description' => 'Compra de diésel para vehículos',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 5,
            'parent_id' => $combustibles->id,
            'is_active' => true,
            'settings' => [
                'aplica_impuesto_combustible' => true,
                'tipo_combustible' => 'diesel',
                'unidad_medida' => 'galones',
            ]
        ]);

        ChartAccount::create([
            'code' => '51030103',
            'name' => 'Lubricantes',
            'description' => 'Aceites y lubricantes para vehículos',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 5,
            'parent_id' => $combustibles->id,
            'is_active' => true,
            'settings' => [
                'aplica_impuesto_combustible' => false,
                'tipo_combustible' => 'lubricante',
                'unidad_medida' => 'litros',
            ]
        ]);

        ChartAccount::create([
            'code' => '510302',
            'name' => 'Mantenimiento de Vehículos',
            'description' => 'Reparaciones y mantenimiento de flota vehicular',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 4,
            'parent_id' => $gastosTransporte->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '510303',
            'name' => 'Seguros de Vehículos',
            'description' => 'Primas de seguros para vehículos',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 4,
            'parent_id' => $gastosTransporte->id,
            'is_active' => true,
        ]);

        // GASTOS ESPECÍFICOS DE IMPUESTOS
        $gastosImpuestos = ChartAccount::create([
            'code' => '5104',
            'name' => 'GASTOS TRIBUTARIOS',
            'description' => 'Impuestos y tasas no recuperables',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 3,
            'parent_id' => $gastosOperacionales->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '510401',
            'name' => 'Impuesto al Combustible No Recuperable',
            'description' => 'Porción del impuesto al combustible que no se puede recuperar',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 4,
            'parent_id' => $gastosImpuestos->id,
            'is_active' => true,
            'settings' => [
                'es_gasto_impuesto' => true,
                'tipo_impuesto' => 'combustible_no_recuperable',
            ]
        ]);

        ChartAccount::create([
            'code' => '510402',
            'name' => 'Multas e Intereses Fiscales',
            'description' => 'Multas por incumplimientos tributarios',
            'type' => ChartAccount::TYPE_EXPENSE,
            'level' => 4,
            'parent_id' => $gastosImpuestos->id,
            'is_active' => true,
        ]);

        // OTROS INGRESOS - Devoluciones de Impuestos
        $otrosIngresos = ChartAccount::create([
            'code' => '42',
            'name' => 'OTROS INGRESOS',
            'description' => 'Ingresos no operacionales',
            'type' => ChartAccount::TYPE_REVENUE,
            'level' => 2,
            'parent_id' => $ingresosPadre->id,
            'is_active' => true,
        ]);

        ChartAccount::create([
            'code' => '4201',
            'name' => 'Devolución de Impuestos',
            'description' => 'Recuperación de impuestos pagados en exceso',
            'type' => ChartAccount::TYPE_REVENUE,
            'level' => 3,
            'parent_id' => $otrosIngresos->id,
            'is_active' => true,
            'settings' => [
                'es_devolucion_impuesto' => true,
            ]
        ]);

        // ===============================================
        // CUENTAS AUXILIARES PARA CONTROL DE COMBUSTIBLE
        // ===============================================

        // Agregar nivel 6 para control detallado (si es necesario)
        // Estas cuentas pueden usarse para control por vehículo, ruta, etc.
    }
}