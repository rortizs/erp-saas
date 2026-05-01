#!/bin/bash

# Script de prueba para el sistema multi-tenant ERP 2025
BASE_URL="http://localhost:8005"

# Colores para output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

echo -e "${BLUE}🧪 Probando sistema multi-tenant ERP 2025${NC}"
echo "=============================================="

# Función para hacer request con tenant
test_tenant_request() {
    local tenant_domain=$1
    local endpoint=$2
    local method=${3:-GET}
    local data=${4:-""}
    
    echo -e "\n${YELLOW}Testing: ${method} ${endpoint} with tenant: ${tenant_domain}${NC}"
    
    if [ "$method" == "POST" ]; then
        response=$(curl -s -X POST \
            -H "Host: $tenant_domain" \
            -H "Content-Type: application/json" \
            -H "Accept: application/json" \
            -d "$data" \
            "$BASE_URL$endpoint")
    else
        response=$(curl -s \
            -H "Host: $tenant_domain" \
            -H "Accept: application/json" \
            "$BASE_URL$endpoint")
    fi
    
    echo "Response: $response"
    
    # Verificar si hay error o si es respuesta válida
    if echo "$response" | grep -q '"tenant_id"'; then
        echo -e "${GREEN}✅ SUCCESS: Tenant context detected${NC}"
    elif echo "$response" | grep -q '"message"'; then
        echo -e "${GREEN}✅ SUCCESS: Got valid JSON response${NC}"
    else
        echo -e "${RED}❌ ERROR: No tenant context or invalid response${NC}"
    fi
}

# Función para login
test_login() {
    local tenant_domain=$1
    local email=$2
    local password=$3
    
    echo -e "\n${BLUE}🔐 Testing login for ${tenant_domain}${NC}"
    
    login_data="{\"email\":\"$email\",\"password\":\"$password\"}"
    
    response=$(curl -s -X POST \
        -H "Host: $tenant_domain" \
        -H "Content-Type: application/json" \
        -H "Accept: application/json" \
        -d "$login_data" \
        "$BASE_URL/api/auth/login")
    
    echo "Login response: $response"
    
    # Extraer token si existe (ahora se llama access_token)
    token=$(echo "$response" | grep -o '"access_token":"[^"]*' | cut -d'"' -f4)
    
    if [ ! -z "$token" ]; then
        echo -e "${GREEN}✅ LOGIN SUCCESS: Token obtained${NC}"
        
        # Probar endpoint protegido
        echo -e "\n${YELLOW}Testing protected endpoint with token${NC}"
        protected_response=$(curl -s \
            -H "Host: $tenant_domain" \
            -H "Accept: application/json" \
            -H "Authorization: Bearer $token" \
            "$BASE_URL/api/auth/me")
        
        echo "Protected endpoint response: $protected_response"
        
        if echo "$protected_response" | grep -q '"email"'; then
            echo -e "${GREEN}✅ PROTECTED ENDPOINT SUCCESS${NC}"
        else
            echo -e "${RED}❌ PROTECTED ENDPOINT FAILED${NC}"
        fi
        
    else
        echo -e "${RED}❌ LOGIN FAILED: No token received${NC}"
    fi
}

echo -e "\n${BLUE}1. Testing basic tenant routing${NC}"
echo "==============================="

# Test 1: Verificar que el tenant dashboard funcione
test_tenant_request "guatemala.localhost" "/"
test_tenant_request "antigua.localhost" "/"
test_tenant_request "mixco.localhost" "/"

echo -e "\n${BLUE}2. Testing tenant info API${NC}"
echo "========================="

# Test 2: Verificar API de info de tenant (requiere auth)
test_tenant_request "guatemala.localhost" "/api/tenant-info"

echo -e "\n${BLUE}3. Testing authentication${NC}"
echo "=========================="

# Test 3: Probar login con credenciales (usando API routes)
test_login "guatemala.localhost" "admin@empresaguatemala.com" "password123"
test_login "antigua.localhost" "admin@cafeteriaantigua.com" "password123"
test_login "mixco.localhost" "admin@ferreteriamixco.com" "password123"

echo -e "\n${BLUE}4. Testing central domain (should fail for tenant routes)${NC}"
echo "========================================"

# Test 4: Verificar que dominios centrales no accedan a rutas tenant
echo -e "\n${YELLOW}Testing central domain access (should get 404 or redirect)${NC}"
response=$(curl -s -H "Accept: application/json" "$BASE_URL/")
echo "Central domain response: $response"

echo -e "\n${GREEN}🎯 Test completed!${NC}"
echo "==================="
echo "Si ves respuestas con 'tenant_id', el sistema multi-tenant está funcionando correctamente."
echo "Si ves errores 404, revisa la configuración de tenancy middleware."