# Script de test pour créer une commande
# Assurez-vous d'avoir un token valide, un produit et une adresse

$baseUrl = "http://127.0.0.1:8000/api/v1"

# ÉTAPE 1: Login pour obtenir un token
Write-Host "`n=== ÉTAPE 1: Login ===" -ForegroundColor Cyan
$loginData = @{
    email = "test@example.com"  # Remplacez par votre email
    password = "password123"     # Remplacez par votre mot de passe
} | ConvertTo-Json

$loginResponse = Invoke-RestMethod -Uri "$baseUrl/auth/login" -Method Post -Body $loginData -ContentType "application/json"
$token = $loginResponse.data.access_token
Write-Host "Token obtenu: $($token.Substring(0,20))..." -ForegroundColor Green

# ÉTAPE 2: Créer une adresse de livraison (si vous n'en avez pas)
Write-Host "`n=== ÉTAPE 2: Vérifier/Créer une adresse ===" -ForegroundColor Cyan
# Note: Vous devrez peut-être créer une route pour gérer les adresses
# Pour l'instant, supposons que vous avez déjà une adresse avec ID = 1

# ÉTAPE 3: Lister les produits disponibles
Write-Host "`n=== ÉTAPE 3: Lister les produits ===" -ForegroundColor Cyan
$headers = @{
    "Authorization" = "Bearer $token"
    "Accept" = "application/json"
}

try {
    $products = Invoke-RestMethod -Uri "$baseUrl/products" -Method Get -Headers $headers
    Write-Host "Produits disponibles:" -ForegroundColor Green
    $products.data.data | Select-Object -First 5 | ForEach-Object {
        Write-Host "  - ID: $($_.id) | Nom: $($_.name) | Prix: $($_.price) €" -ForegroundColor White
    }
    
    # Prendre le premier produit disponible
    $productId = $products.data.data[0].id
    Write-Host "`nProduit sélectionné: ID $productId" -ForegroundColor Yellow
} catch {
    Write-Host "Erreur lors de la récupération des produits: $_" -ForegroundColor Red
    exit
}

# ÉTAPE 4: Créer la commande
Write-Host "`n=== ÉTAPE 4: Créer la commande ===" -ForegroundColor Cyan
$orderData = @{
    product_id = $productId
    shipping_address_id = 1  # Remplacez par un ID d'adresse valide
    quantity = 1
    shipping_cost = 5.00
} | ConvertTo-Json

Write-Host "Données de la commande:" -ForegroundColor Yellow
Write-Host $orderData

try {
    $orderResponse = Invoke-RestMethod -Uri "$baseUrl/orders" -Method Post -Body $orderData -Headers $headers -ContentType "application/json"
    
    Write-Host "`n✓ Commande créée avec succès!" -ForegroundColor Green
    Write-Host "Order ID: $($orderResponse.data.id)" -ForegroundColor White
    Write-Host "Status: $($orderResponse.data.status)" -ForegroundColor White
    Write-Host "Total: $($orderResponse.data.total) €" -ForegroundColor White
    
    # Afficher la réponse complète
    Write-Host "`nRéponse complète:" -ForegroundColor Cyan
    $orderResponse | ConvertTo-Json -Depth 5
    
} catch {
    Write-Host "`n✗ Erreur lors de la création de la commande:" -ForegroundColor Red
    Write-Host $_.Exception.Message -ForegroundColor Red
    
    if ($_.ErrorDetails.Message) {
        Write-Host "`nDétails de l'erreur:" -ForegroundColor Yellow
        $_.ErrorDetails.Message | ConvertFrom-Json | ConvertTo-Json -Depth 5
    }
}
