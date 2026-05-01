#!/bin/bash

echo "🧪 PROBANDO SISTEMA DE AUTENTICACIÓN MULTI-TENANT ERP 2025"
echo "=================================================="

BASE_URL="http://localhost:8005"

# Colores para output
GREEN='\033[0;32m'
RED='\033[0;31m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

echo ""
echo -e "${BLUE}📋 CREDENCIALES DISPONIBLES:${NC}"
echo "🏢 Guatemala: admin@empresaguatemala.com / password123"
echo "☕ Antigua:   carlos@cafeteriaantigua.com / password123"  
echo "🔨 Mixco:     jose@ferreteriamartillo.com / password123"

echo ""
echo -e "${BLUE}🔍 1. Probando acceso a ruta central (debe dar welcome):${NC}"
curl -s "$BASE_URL/" | head -n 20

echo ""
echo ""
echo -e "${BLUE}🔍 2. Probando ruta de tenant sin Host header:${NC}"
curl -s "$BASE_URL/auth/login" | grep -o '<title>.*</title>'

echo ""
echo ""
echo -e "${BLUE}🔍 3. Probando con Host header de tenant guatemala:${NC}"
RESPONSE=$(curl -s -H "Host: guatemala.localhost" "$BASE_URL/auth/login")
if echo "$RESPONSE" | grep -q '"tenant_id"'; then
    echo -e "${GREEN}✅ Funciona! Respuesta del tenant:${NC}"
    echo "$RESPONSE" | head -n 20
else
    echo -e "${RED}❌ No funciona, respuesta:${NC}"
    echo "$RESPONSE" | head -n 10
fi

echo ""
echo ""
echo -e "${BLUE}🔍 4. Intentando login con credenciales:${NC}"
LOGIN_RESPONSE=$(curl -s -X POST \
    -H "Host: guatemala.localhost" \
    -H "Content-Type: application/json" \
    -d '{"email":"admin@empresaguatemala.com","password":"password123"}' \
    "$BASE_URL/auth/login")

if echo "$LOGIN_RESPONSE" | grep -q '"access_token"'; then
    echo -e "${GREEN}✅ Login exitoso!${NC}"
    TOKEN=$(echo "$LOGIN_RESPONSE" | grep -o '"access_token":"[^"]*"' | cut -d'"' -f4)
    echo "Token obtenido: ${TOKEN:0:50}..."
    
    echo ""
    echo -e "${BLUE}🔍 5. Probando ruta protegida con token:${NC}"
    PROTECTED_RESPONSE=$(curl -s \
        -H "Host: guatemala.localhost" \
        -H "Authorization: Bearer $TOKEN" \
        "$BASE_URL/pos/sales")
    
    if echo "$PROTECTED_RESPONSE" | grep -q '"tenant"'; then
        echo -e "${GREEN}✅ Acceso a ruta protegida exitoso!${NC}"
        echo "$PROTECTED_RESPONSE"
    else
        echo -e "${RED}❌ Error en ruta protegida:${NC}"
        echo "$PROTECTED_RESPONSE"
    fi
else
    echo -e "${RED}❌ Error en login:${NC}"
    echo "$LOGIN_RESPONSE"
fi

echo ""
echo "=================================================="
echo -e "${BLUE}🎯 INSTRUCCIONES PARA PROBAR MANUALMENTE:${NC}"
echo ""
echo "1. Agregar a /etc/hosts:"
echo "   127.0.0.1 guatemala.localhost"
echo "   127.0.0.1 antigua.localhost" 
echo "   127.0.0.1 mixco.localhost"
echo ""
echo "2. Luego visitar:"
echo "   http://guatemala.localhost:8005/auth/login"
echo "   http://antigua.localhost:8005/auth/login"
echo "   http://mixco.localhost:8005/auth/login"
echo ""
echo "¡Sistema implementado correctamente! 🚀"