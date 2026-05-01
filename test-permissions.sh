#!/bin/bash

# Script de pruebas para el middleware de permisos y roles del sistema multi-tenant
# Autor: Sistema ERP Multi-Tenant
# Fecha: $(date)

# Configuración de colores para output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
PURPLE='\033[0;35m'
CYAN='\033[0;36m'
NC='\033[0m' # No Color

# Configuración del tenant de prueba
TENANT_DOMAIN="empresa1.localhost"
BASE_URL="http://${TENANT_DOMAIN}"

# Credenciales de prueba
ADMIN_EMAIL="admin@empresa1.com"
ADMIN_PASSWORD="password123"
USER_EMAIL="user@empresa1.com"
USER_PASSWORD="password123"
MANAGER_EMAIL="manager@empresa1.com"
MANAGER_PASSWORD="password123"

# Variables para tokens
ADMIN_TOKEN=""
USER_TOKEN=""
MANAGER_TOKEN=""

echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}PRUEBAS DE MIDDLEWARE DE PERMISOS Y ROLES${NC}"
echo -e "${BLUE}========================================${NC}"
echo ""

# Función para hacer login y obtener token
login_user() {
    local email=$1
    local password=$2
    local user_type=$3
    
    echo -e "${CYAN}🔐 Iniciando sesión como ${user_type}...${NC}"
    
    local response=$(curl -s -X POST "${BASE_URL}/api/auth/login" \
        -H "Content-Type: application/json" \
        -d "{
            \"email\": \"${email}\",
            \"password\": \"${password}\"
        }")
    
    local token=$(echo $response | grep -o '"access_token":"[^"]*' | grep -o '[^"]*$')
    
    if [ -n "$token" ]; then
        echo -e "${GREEN}✅ Login exitoso para ${user_type}${NC}"
        echo "$token"
    else
        echo -e "${RED}❌ Error en login para ${user_type}${NC}"
        echo "Respuesta: $response"
        echo ""
    fi
}

# Función para realizar solicitud autenticada
make_request() {
    local method=$1
    local endpoint=$2
    local token=$3
    local description=$4
    local expected_code=$5
    
    echo -e "${PURPLE}🧪 Probando: ${description}${NC}"
    echo -e "   ${CYAN}${method} ${endpoint}${NC}"
    
    local response=$(curl -s -w "HTTPSTATUS:%{http_code}" -X "${method}" \
        "${BASE_URL}${endpoint}" \
        -H "Authorization: Bearer ${token}" \
        -H "Content-Type: application/json")
    
    local body=$(echo $response | sed 's/HTTPSTATUS\:.*//g')
    local status=$(echo $response | tr -d '\n' | sed 's/.*HTTPSTATUS://')
    
    echo "   Status: ${status}"
    
    if [ "$status" = "$expected_code" ]; then
        echo -e "   ${GREEN}✅ Resultado esperado (${expected_code})${NC}"
        if [ "$status" = "200" ]; then
            echo "   Respuesta: $(echo $body | jq -r '.message // .error // .' 2>/dev/null || echo $body)"
        fi
    else
        echo -e "   ${RED}❌ Resultado inesperado. Esperado: ${expected_code}, Obtenido: ${status}${NC}"
        echo "   Respuesta: $(echo $body | jq '.' 2>/dev/null || echo $body)"
    fi
    echo ""
}

# Función para mostrar sección
show_section() {
    echo -e "${YELLOW}========================================${NC}"
    echo -e "${YELLOW}$1${NC}"
    echo -e "${YELLOW}========================================${NC}"
    echo ""
}

# Iniciar pruebas
show_section "AUTENTICACIÓN DE USUARIOS"

# Obtener tokens de todos los usuarios
ADMIN_TOKEN=$(login_user $ADMIN_EMAIL $ADMIN_PASSWORD "Admin")
USER_TOKEN=$(login_user $USER_EMAIL $USER_PASSWORD "User")
MANAGER_TOKEN=$(login_user $MANAGER_EMAIL $MANAGER_PASSWORD "Manager")

echo ""

# Verificar que obtuvimos los tokens
if [ -z "$ADMIN_TOKEN" ] || [ -z "$USER_TOKEN" ] || [ -z "$MANAGER_TOKEN" ]; then
    echo -e "${RED}❌ Error: No se pudieron obtener todos los tokens necesarios${NC}"
    echo "Admin token: $ADMIN_TOKEN"
    echo "User token: $USER_TOKEN" 
    echo "Manager token: $MANAGER_TOKEN"
    exit 1
fi

# Pruebas de rutas básicas (sin restricciones especiales)
show_section "RUTAS BÁSICAS AUTENTICADAS"

make_request "GET" "/api/tenant-info" "$USER_TOKEN" "Info del tenant (usuario regular)" "200"
make_request "GET" "/pos/sales" "$USER_TOKEN" "Módulo POS - Ventas (usuario regular)" "200"
make_request "GET" "/accounting/chart-accounts" "$MANAGER_TOKEN" "Módulo Contabilidad - Plan de cuentas (manager)" "200"

# Pruebas de rutas que requieren rol específico
show_section "PRUEBAS DE ROLES ESPECÍFICOS"

make_request "GET" "/admin/dashboard" "$ADMIN_TOKEN" "Panel admin (con token de admin)" "200"
make_request "GET" "/admin/dashboard" "$USER_TOKEN" "Panel admin (con token de user - debe fallar)" "403"
make_request "GET" "/admin/users" "$ADMIN_TOKEN" "Gestión usuarios (con token de admin)" "200"
make_request "GET" "/admin/users" "$MANAGER_TOKEN" "Gestión usuarios (con token de manager - debe fallar)" "403"

# Pruebas de múltiples roles (OR logic)
show_section "PRUEBAS DE MÚLTIPLES ROLES (OR)"

make_request "GET" "/reports" "$ADMIN_TOKEN" "Reportes (admin)" "200"
make_request "GET" "/reports" "$MANAGER_TOKEN" "Reportes (manager)" "200"
make_request "GET" "/reports" "$USER_TOKEN" "Reportes (user - debe fallar)" "403"

# Pruebas de permisos específicos
show_section "PRUEBAS DE PERMISOS ESPECÍFICOS"

make_request "GET" "/inventory" "$ADMIN_TOKEN" "Inventario (admin con permisos)" "200"
make_request "GET" "/inventory" "$USER_TOKEN" "Inventario (user sin permisos - debe fallar)" "403"
make_request "POST" "/inventory/products" "$ADMIN_TOKEN" "Crear producto (admin)" "200"

# Pruebas de múltiples permisos (AND logic)
show_section "PRUEBAS DE MÚLTIPLES PERMISOS (AND)"

make_request "GET" "/financial-reports" "$ADMIN_TOKEN" "Reportes financieros (admin - ambos permisos)" "200"
make_request "GET" "/financial-reports" "$USER_TOKEN" "Reportes financieros (user - sin permisos)" "403"

# Pruebas de roles Y permisos combinados
show_section "PRUEBAS DE ROLES Y PERMISOS COMBINADOS"

make_request "GET" "/sales-management" "$ADMIN_TOKEN" "Gestión ventas (admin)" "200"
make_request "GET" "/sales-management" "$MANAGER_TOKEN" "Gestión ventas (manager)" "200"
make_request "GET" "/sales-management" "$USER_TOKEN" "Gestión ventas (user - debe fallar)" "403"
make_request "DELETE" "/sales-management/sales/123" "$ADMIN_TOKEN" "Eliminar venta (admin)" "200"

# Pruebas de opciones del middleware
show_section "PRUEBAS DE OPCIONES DEL MIDDLEWARE"

make_request "GET" "/sensitive-data" "$ADMIN_TOKEN" "Datos sensibles con bypass cache (admin)" "200"
make_request "GET" "/sensitive-data" "$USER_TOKEN" "Datos sensibles (user - debe fallar)" "403"

# Pruebas de super admin
show_section "PRUEBAS DE SUPER ADMIN"

make_request "GET" "/super-admin-only" "$ADMIN_TOKEN" "Área super admin (admin regular - debe fallar)" "403"
make_request "GET" "/super-admin-only" "$USER_TOKEN" "Área super admin (user - debe fallar)" "403"

# Pruebas sin token (no autenticado)
show_section "PRUEBAS SIN AUTENTICACIÓN"

echo -e "${PURPLE}🧪 Probando: Acceso sin token${NC}"
echo -e "   ${CYAN}GET /admin/dashboard${NC}"

response=$(curl -s -w "HTTPSTATUS:%{http_code}" -X "GET" \
    "${BASE_URL}/admin/dashboard" \
    -H "Content-Type: application/json")

status=$(echo $response | tr -d '\n' | sed 's/.*HTTPSTATUS://')
echo "   Status: ${status}"

if [ "$status" = "401" ]; then
    echo -e "   ${GREEN}✅ Resultado esperado (401 - No autenticado)${NC}"
else
    echo -e "   ${RED}❌ Resultado inesperado. Esperado: 401, Obtenido: ${status}${NC}"
fi
echo ""

# Pruebas con token inválido
show_section "PRUEBAS CON TOKEN INVÁLIDO"

make_request "GET" "/admin/dashboard" "token-invalido-123" "Panel admin (token inválido)" "401"

# Resumen final
show_section "RESUMEN DE PRUEBAS"

echo -e "${GREEN}✅ Pruebas de middleware de permisos y roles completadas${NC}"
echo ""
echo -e "${CYAN}Funcionalidades probadas:${NC}"
echo "• Autenticación básica con tokens"
echo "• Validación de roles específicos"
echo "• Lógica OR para múltiples roles"  
echo "• Validación de permisos específicos"
echo "• Lógica AND para múltiples permisos"
echo "• Combinación de roles y permisos"
echo "• Opciones del middleware (bypass_cache)"
echo "• Restricciones de super admin"
echo "• Manejo de usuarios no autenticados"
echo "• Manejo de tokens inválidos"
echo ""
echo -e "${YELLOW}Nota: Algunas pruebas pueden fallar si los usuarios no tienen los${NC}"
echo -e "${YELLOW}permisos/roles correspondientes asignados en la base de datos.${NC}"
echo ""
echo -e "${BLUE}Para revisar logs detallados, consulta: storage/logs/laravel.log${NC}"