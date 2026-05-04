<?php

namespace App\Services;

use App\Models\Tenant\Invoice;
use App\Models\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FelService
{
    // Endpoint FEEL/INFILE Guatemala
    private const ENDPOINT = 'https://certificador.feel.com.gt/fel/procesounificado/transaccion/v2/xml';
    private const ENDPOINT_ANULACION = 'https://certificador.feel.com.gt/fel/procesounificado/transaccion/v2/xml';

    // IVA Guatemala (incluido en el precio — se extrae, no se agrega)
    private const IVA_RATE = 0.12;

    public function autorizarFactura(Invoice $invoice): array
    {
        $tenant = tenant();

        $this->validarCredenciales($tenant);

        $xml = $this->generarXml($invoice, $tenant);
        $response = $this->enviarAFel($xml, $tenant);

        if (empty($response['uuid'])) {
            $error = $response['descripcion_errores'][0]['mensaje_error']
                ?? $response['descripcion']
                ?? 'Error desconocido de FEL';

            throw new \RuntimeException("FEL rechazó la factura: {$error}");
        }

        return [
            'uuid'   => $response['uuid'],
            'serie'  => $response['serie'] ?? null,
            'numero' => $response['numero'] ?? null,
            'fecha'  => $response['fecha'] ?? now()->toIso8601String(),
            'xml'    => $xml,
        ];
    }

    public function anularFactura(Invoice $invoice, string $motivo): array
    {
        $tenant = tenant();

        $this->validarCredenciales($tenant);

        if (!$invoice->fel_uuid) {
            throw new \RuntimeException('La factura no tiene UUID FEL — no puede anularse.');
        }

        $xml = $this->generarXmlAnulacion($invoice, $tenant, $motivo);
        $response = $this->enviarAFel($xml, $tenant);

        if (empty($response['uuid'])) {
            $error = $response['descripcion_errores'][0]['mensaje_error']
                ?? 'Error desconocido de FEL en anulación';

            throw new \RuntimeException("FEL rechazó la anulación: {$error}");
        }

        return [
            'uuid_anulacion' => $response['uuid'],
            'fecha'          => $response['fecha'] ?? now()->toIso8601String(),
        ];
    }

    public function generarXml(Invoice $invoice, $tenant): string
    {
        $invoice->loadMissing(['items.product', 'customer']);

        $fechaHora = now()->setTimezone('America/Guatemala')->format('Y-m-d\TH:i:s-06:00');
        $tipo = $this->mapearTipoDocumento($invoice->type);

        $items = $this->construirItemsXml($invoice->items);
        $totales = $this->calcularTotales($invoice->items);

        $nitReceptor = $invoice->customer_nit ?: 'CF'; // CF = Consumidor Final

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<dte:GTDocumento xmlns:ds="http://www.w3.org/2000/09/xmldsig#" ';
        $xml .= 'xmlns:dte="http://www.sat.gob.gt/dte/fel/0.2.0" Version="0.1">' . "\n";
        $xml .= '  <dte:SAT ClaseDocumento="dte">' . "\n";
        $xml .= '    <dte:DTE ID="DatosCertificados">' . "\n";
        $xml .= '      <dte:DatosEmision>' . "\n";
        $xml .= '        <dte:DatosGenerales CodigoMoneda="GTQ" ';
        $xml .= 'FechaHoraEmision="' . $fechaHora . '" ';
        $xml .= 'Tipo="' . $tipo . '"/>' . "\n";

        // Emisor
        $xml .= '        <dte:Emisor ';
        $xml .= 'NombreComercial="' . $this->xml($tenant->fel_nombre_comercial) . '" ';
        $xml .= 'NITEmisor="' . $this->xml($tenant->fel_nit) . '" ';
        $xml .= 'NombreEmisor="' . $this->xml($tenant->fel_razon_social) . '" ';
        $xml .= 'CodigoEstablecimiento="' . $this->xml($tenant->fel_codigo_establecimiento) . '" ';
        $xml .= 'AfiliacionIVA="' . $this->xml($tenant->fel_afiliacion_iva ?? 'GEN') . '">' . "\n";
        $xml .= '          <dte:DireccionEmisor>' . "\n";
        $xml .= '            <dte:Direccion>' . $this->xml($tenant->fel_direccion ?? 'Ciudad') . '</dte:Direccion>' . "\n";
        $xml .= '            <dte:CodigoPostal>01001</dte:CodigoPostal>' . "\n";
        $xml .= '            <dte:Municipio>Guatemala</dte:Municipio>' . "\n";
        $xml .= '            <dte:Departamento>Guatemala</dte:Departamento>' . "\n";
        $xml .= '            <dte:Pais>GT</dte:Pais>' . "\n";
        $xml .= '          </dte:DireccionEmisor>' . "\n";
        $xml .= '        </dte:Emisor>' . "\n";

        // Receptor
        $xml .= '        <dte:Receptor ';
        $xml .= 'NombreReceptor="' . $this->xml($invoice->customer_name ?? 'Consumidor Final') . '" ';
        $xml .= 'IDReceptor="' . $this->xml($nitReceptor) . '" ';
        $xml .= 'TipoEspecialReceptor="" ';
        $xml .= 'CorreoReceptor="' . $this->xml($invoice->customer_email ?? '') . '">' . "\n";
        $xml .= '          <dte:DireccionReceptor>' . "\n";
        $xml .= '            <dte:Direccion>' . $this->xml($invoice->customer_address ?? 'Ciudad') . '</dte:Direccion>' . "\n";
        $xml .= '            <dte:CodigoPostal>01001</dte:CodigoPostal>' . "\n";
        $xml .= '            <dte:Municipio>Guatemala</dte:Municipio>' . "\n";
        $xml .= '            <dte:Departamento>Guatemala</dte:Departamento>' . "\n";
        $xml .= '            <dte:Pais>GT</dte:Pais>' . "\n";
        $xml .= '          </dte:DireccionReceptor>' . "\n";
        $xml .= '        </dte:Receptor>' . "\n";

        // Frases (tipo de operación fiscal)
        $xml .= '        <dte:Frases>' . "\n";
        $xml .= '          <dte:Frase ';
        $xml .= 'CodigoEscenario="' . ($tenant->fel_codigo_escenario ?? '1') . '" ';
        $xml .= 'TipoFrase="' . ($tenant->fel_tipo_frase ?? '1') . '"/>' . "\n";
        $xml .= '        </dte:Frases>' . "\n";

        // Items
        $xml .= '        <dte:Items>' . "\n";
        $xml .= $items;
        $xml .= '        </dte:Items>' . "\n";

        // Totales
        $xml .= '        <dte:Totales>' . "\n";
        $xml .= '          <dte:TotalImpuestos>' . "\n";
        $xml .= '            <dte:TotalImpuesto NombreCorto="IVA" TotalMontoImpuesto="';
        $xml .= number_format($totales['total_iva'], 2, '.', '') . '"/>' . "\n";
        $xml .= '          </dte:TotalImpuestos>' . "\n";
        $xml .= '          <dte:GranTotal>' . number_format($totales['gran_total'], 2, '.', '') . '</dte:GranTotal>' . "\n";
        $xml .= '        </dte:Totales>' . "\n";
        $xml .= '      </dte:DatosEmision>' . "\n";
        $xml .= '    </dte:DTE>' . "\n";
        $xml .= '  </dte:SAT>' . "\n";
        $xml .= '</dte:GTDocumento>';

        return $xml;
    }

    // =========================================================================
    // PRIVADOS
    // =========================================================================

    private function construirItemsXml($items): string
    {
        $xml = '';
        $numero = 1;

        foreach ($items as $item) {
            // IVA incluido en precio — se extrae
            $total = (float) $item->total_amount;
            $gravable = round($total / (1 + self::IVA_RATE), 2);
            $iva = round($total - $gravable, 2);
            $precioUnitario = round((float) $item->unit_price / (1 + self::IVA_RATE), 6);

            $xml .= '          <dte:Item BienOServicio="B" NumeroLinea="' . $numero . '">' . "\n";
            $xml .= '            <dte:Cantidad>' . number_format((float) $item->quantity, 6, '.', '') . '</dte:Cantidad>' . "\n";
            $xml .= '            <dte:UnidadMedida>' . $this->xml($item->unit_measure ?? 'UND') . '</dte:UnidadMedida>' . "\n";
            $xml .= '            <dte:Descripcion>' . $this->xml($item->description ?? $item->product_name) . '</dte:Descripcion>' . "\n";
            $xml .= '            <dte:PrecioUnitario>' . number_format($precioUnitario, 6, '.', '') . '</dte:PrecioUnitario>' . "\n";
            $xml .= '            <dte:Precio>' . number_format($gravable, 2, '.', '') . '</dte:Precio>' . "\n";
            $xml .= '            <dte:Descuento>0.00</dte:Descuento>' . "\n";
            $xml .= '            <dte:Impuestos>' . "\n";
            $xml .= '              <dte:Impuesto>' . "\n";
            $xml .= '                <dte:NombreCorto>IVA</dte:NombreCorto>' . "\n";
            $xml .= '                <dte:CodigoUnidadGravable>1</dte:CodigoUnidadGravable>' . "\n";
            $xml .= '                <dte:MontoGravable>' . number_format($gravable, 2, '.', '') . '</dte:MontoGravable>' . "\n";
            $xml .= '                <dte:MontoImpuesto>' . number_format($iva, 2, '.', '') . '</dte:MontoImpuesto>' . "\n";
            $xml .= '              </dte:Impuesto>' . "\n";
            $xml .= '            </dte:Impuestos>' . "\n";
            $xml .= '            <dte:Total>' . number_format($total, 2, '.', '') . '</dte:Total>' . "\n";
            $xml .= '          </dte:Item>' . "\n";

            $numero++;
        }

        return $xml;
    }

    private function calcularTotales($items): array
    {
        $granTotal = 0;
        $totalIva = 0;

        foreach ($items as $item) {
            $total = (float) $item->total_amount;
            $gravable = round($total / (1 + self::IVA_RATE), 2);
            $iva = round($total - $gravable, 2);

            $granTotal += $total;
            $totalIva += $iva;
        }

        return [
            'gran_total' => round($granTotal, 2),
            'total_iva'  => round($totalIva, 2),
        ];
    }

    private function generarXmlAnulacion(Invoice $invoice, $tenant, string $motivo): string
    {
        $fechaHora = now()->setTimezone('America/Guatemala')->format('Y-m-d\TH:i:s-06:00');
        $fechaEmision = $invoice->fel_authorized_at
            ? $invoice->fel_authorized_at->setTimezone('America/Guatemala')->format('Y-m-d\TH:i:s-06:00')
            : $fechaHora;

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<dte:GTAnulacionDocumento xmlns:dte="http://www.sat.gob.gt/dte/fel/0.2.0" Version="0.1">' . "\n";
        $xml .= '  <dte:SAT>' . "\n";
        $xml .= '    <dte:AnulacionDTE ID="DatosCertificados">' . "\n";
        $xml .= '      <dte:DatosGenerales IDNuevoDocumento="" ';
        $xml .= 'IDDocumentoAnular="' . $this->xml($invoice->fel_uuid) . '" ';
        $xml .= 'FechaEmisionDocumentoAnular="' . $fechaEmision . '" ';
        $xml .= 'FechaHoraAnulacion="' . $fechaHora . '" ';
        $xml .= 'IDReceptor="' . $this->xml($invoice->customer_nit ?? 'CF') . '" ';
        $xml .= 'NombreReceptor="' . $this->xml($invoice->customer_name ?? 'Consumidor Final') . '" ';
        $xml .= 'NITEmisor="' . $this->xml($tenant->fel_nit) . '" ';
        $xml .= 'MotivoAnulacion="' . $this->xml($motivo) . '"/>' . "\n";
        $xml .= '    </dte:AnulacionDTE>' . "\n";
        $xml .= '  </dte:SAT>' . "\n";
        $xml .= '</dte:GTAnulacionDocumento>';

        return $xml;
    }

    private function enviarAFel(string $xml, $tenant): array
    {
        $identificador = now()->format('YmdHis') . rand(100, 999);

        try {
            $response = Http::timeout(30)
                ->withHeaders([
                    'UsuarioAPI'   => $tenant->fel_usuario_api,
                    'LlaveAPI'     => $tenant->fel_llave_api,
                    'UsuarioFirma' => $tenant->fel_usuario_firma,
                    'LlaveFirma'   => $tenant->fel_llave_firma,
                    'Identificador' => $identificador,
                ])
                ->withBody($xml, 'application/xml')
                ->post(self::ENDPOINT);

            return $response->json() ?? [];
        } catch (\Exception $e) {
            Log::error('FEL HTTP error', [
                'message'    => $e->getMessage(),
                'tenant'     => tenant('id'),
                'identificador' => $identificador,
            ]);
            throw new \RuntimeException('Error de comunicación con FEL: ' . $e->getMessage());
        }
    }

    private function validarCredenciales($tenant): void
    {
        $required = ['fel_usuario_api', 'fel_llave_api', 'fel_usuario_firma', 'fel_llave_firma', 'fel_nit'];

        foreach ($required as $field) {
            if (empty($tenant->$field)) {
                throw new \RuntimeException("Credenciales FEL incompletas: falta {$field}. Configurá las credenciales del tenant.");
            }
        }
    }

    private function mapearTipoDocumento(string $type): string
    {
        return match ($type) {
            'credit_note' => 'NCRE',
            'debit_note'  => 'NDEB',
            default       => 'FACT',
        };
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }
}
