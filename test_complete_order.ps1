# Script complet pour tester la création d'une commande
# Ce script va :
# 1. Se connecter
# 2. Créer une adresse si nécessaire
# 3. Lister les produits
# 4. Créer une commande

$baseUrl = "http://127.0.0.1:8000/api/v1"

# ============================================
# CONFIGURATION - MODIFIEZ ICI
# ============================================
$email = "test@example.com"      # ← Votre email
$password = "password123"         # ← Votre mot de passe

Write-Host "`n╔════════════════════════════════════════╗" -ForegroundColor Cyan
Write-Host "║   TEST COMPLET DE CRÉATION COMMANDE   ║" -ForegroundColor Cyan
Write-Host "╚════════════════════════════════════════╝" -ForegroundColor Cyan

# ============================================
# ÉTAPE 1: LOGIN
# ============================================
Write-Host "`n[1/5] Connexion..." -ForegroundColor Yellow

$loginData = @{
    email = $email
    password = $password
} | ConvertTo-Json

try {
    $loginResponse = Invoke-RestMethod -Uri "$baseUrl/auth/login" -Method Post -Body $loginData -ContentType "application/json"
    $token = $loginResponse.data.access_token
    Write-Host "  ✓ Connecté avec succès" -ForegroundColor Green
} catch {
    Write-Host "  ✗ Erreur de connexion" -ForegroundColor Red
    if ($_.ErrorDetails.Message) {
        $_.ErrorDetails.Message | ConvertFrom-Json | ConvertTo-Json
    }
    exit
}

$headers = @{
    "Authorization" = "Bearer $token"
    "Accept" = "application/json"
    "Content-Type" = "application/json"
}

# ============================================
# ÉTAPE 2: VÉRIFIER/CRÉER UNE ADRESSE
# ============================================
Write-Host "`n[2/5] Vérification des adresses..." -ForegroundColor Yellow

try {
    $addressesResponse = Invoke-RestMethod -Uri "$baseUrl/addresses" -Method Get -Headers $headers
    
    if ($addressesResponse.data.Count -eq 0) {
        Write-Host "  → Aucune adresse trouvée, création d'une adresse de test..." -ForegroundColor Cyan
        
        $newAddress = @{
            label = "Domicile"
            street = "123 Rue de Test"
            city = "Paris"
            postal_code = "75001"
            state = "Île-de-France"
            country = "France"
            is_default = $true
        } | ConvertTo-Json
        
        $addressResponse = Invoke-RestMethod -Uri "$baseUrl/addresses" -Method Post -Body $newAddress -Headers $headers
        $addressId = $addressResponse.data.id
        Write-Host "  ✓ Adresse créée (ID: $addressId)" -ForegroundColor Green
    } else {
        $addressId = $addressesResponse.data[0].id
        Write-Host "  ✓ Adresse trouvée (ID: $addressId)" -ForegroundColor Green
        Write-Host "    $($addressesResponse.data[0].street), $($addressesResponse.data[0].city)" -ForegroundColor Gray
    }
} catch {
    Write-Host "  ✗ Erreur lors de la gestion des adresses" -ForegroundColor Red
    if ($_.ErrorDetails.Message) {
        $_.ErrorDetails.Message
    }
    exit
}

# ============================================
# ÉTAPE 3: LISTER LES PRODUITS
# ============================================
Write-Host "`n[3/5] Recherche de produits disponibles..." -ForegroundColor Yellow

try {
    $productsResponse = Invoke-RestMethod -Uri "$baseUrl/products" -Method Get -Headers $headers
    
    if ($productsResponse.data.data.Count -eq 0) {
        Write-Host "  ✗ Aucun produit disponible" -ForegroundColor Red
        Write-Host "    Veuillez créer un produit d'abord" -ForegroundColor Yellow
        exit
    }
    
    Write-Host "  ✓ Produits disponibles:" -ForegroundColor Green
    $productsResponse.data.data | Select-Object -First 3 | ForEach-Object {
        Write-Host "    • ID: $($_.id) | $($_.name) - $($_.price) €" -ForegroundColor Gray
    }
    
    $productId = $productsResponse.data.data[0].id
    $productName = $productsResponse.data.data[0].name
    $productPrice = $productsResponse.data.data[0].price
    
    Write-Host "`n  → Produit sélectionné: $productName (ID: $productId)" -ForegroundColor Cyan
    
} catch {
    Write-Host "  ✗ Erreur lors de la récupération des produits" -ForegroundColor Red
    exit
}

# ============================================
# ÉTAPE 4: CRÉER LA COMMANDE
# ============================================
Write-Host "`n[4/5] Création de la commande..." -ForegroundColor Yellow

$orderData = @{
    product_id = $productId
    shipping_address_id = $addressId
    quantity = 1
    shipping_cost = 5.00
} | ConvertTo-Json

try {
    $orderResponse = Invoke-RestMethod -Uri "$baseUrl/orders" -Method Post -Body $orderData -Headers $headers
    
    Write-Host "  ✓ Commande créée avec succès!" -ForegroundColor Green
    Write-Host "`n  ╔════════════════════════════════════╗" -ForegroundColor Green
    Write-Host "  ║      DÉTAILS DE LA COMMANDE       ║" -ForegroundColor Green
    Write-Host "  ╚════════════════════════════════════╝" -ForegroundColor Green
    Write-Host "    Order ID      : $($orderResponse.data.id)" -ForegroundColor White
    Write-Host "    Status        : $($orderResponse.data.status)" -ForegroundColor White
    Write-Host "    Subtotal      : $($orderResponse.data.subtotal) €" -ForegroundColor White
    Write-Host "    Shipping      : $($orderResponse.data.shipping_cost) €" -ForegroundColor White
    Write-Host "    Total         : $($orderResponse.data.total) €" -ForegroundColor White
    
} catch {
    Write-Host "  ✗ Erreur lors de la création de la commande" -ForegroundColor Red
    
    if ($_.ErrorDetails.Message) {
        $errorDetails = $_.ErrorDetails.Message | ConvertFrom-Json
        Write-Host "`n  Message: $($errorDetails.message)" -ForegroundColor Yellow
        
        if ($errorDetails.errors) {
            Write-Host "`n  Erreurs de validation:" -ForegroundColor Yellow
            $errorDetails.errors.PSObject.Properties | ForEach-Object {
                Write-Host "    • $($_.Name): $($_.Value -join ', ')" -ForegroundColor Red
            }
        }
    }
    exit
}

# ============================================
# ÉTAPE 5: VÉRIFIER LA COMMANDE
# ============================================
Write-Host "`n[5/5] Vérification de la commande..." -ForegroundColor Yellow

try {
    $myOrdersResponse = Invoke-RestMethod -Uri "$baseUrl/orders/my-orders" -Method Get -Headers $headers
    
    Write-Host "  ✓ Vous avez $($myOrdersResponse.data.total) commande(s)" -ForegroundColor Green
    
} catch {
    Write-Host "  ✗ Erreur lors de la vérification" -ForegroundColor Red
}

Write-Host "`n╔════════════════════════════════════════╗" -ForegroundColor Green
Write-Host "║          TEST TERMINÉ AVEC SUCCÈS      ║" -ForegroundColor Green
Write-Host "╚════════════════════════════════════════╝" -ForegroundColor Green
Write-Host ""
