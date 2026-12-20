# Automated Firebase Setup & Deployment Script (Somali National Blood Donation System)
# Run in Windows PowerShell:
#   cd C:\xampp\htdocs\Somali_National_Blood_Donation_System
#   powershell -ExecutionPolicy Bypass -File .\deploy_firebase.ps1

$ErrorActionPreference = "Continue"
Set-Location $PSScriptRoot

Write-Host "=== 1. Checking Node.js & Firebase CLI ===" -ForegroundColor Cyan
node --version
if ($LASTEXITCODE -ne 0) {
    Write-Host "ERROR: Node.js (>= 20) is required. Install from https://nodejs.org/en/download" -ForegroundColor Red
    exit 1
}
npx -y firebase-tools@latest --version
if ($LASTEXITCODE -ne 0) {
    Write-Host "ERROR: Firebase CLI failed to load." -ForegroundColor Red
    exit 1
}

Write-Host "`n=== 2. Signing in to Firebase (Google Account) ===" -ForegroundColor Cyan
npx -y firebase-tools@latest login
if ($LASTEXITCODE -ne 0) {
    Write-Host "ERROR: Firebase login was not completed." -ForegroundColor Red
    exit 1
}

$rand = Get-Random -Minimum 1000 -Maximum 9999
$defaultId = "somali-blood-$rand"
$projectId = Read-Host "`nEnter new Firebase Project ID (lowercase, 6-30 chars, or press Enter for '$defaultId')"
if ([string]::IsNullOrWhiteSpace($projectId)) {
    $projectId = $defaultId
}
$projectId = $projectId.Trim().ToLower()

Write-Host "`n=== 3. Creating Firebase Project '$projectId' ===" -ForegroundColor Cyan
npx -y firebase-tools@latest projects:create $projectId --display-name "Somali National Blood System"
npx -y firebase-tools@latest use $projectId --add

Write-Host "`n=== 4. Creating Firebase Web App & Saving assets/firebase-config.js ===" -ForegroundColor Cyan
npx -y firebase-tools@latest apps:create web "somali-blood-web" --project $projectId
$appsRaw = npx -y firebase-tools@latest apps:list WEB --project $projectId --json
$appsJson = $appsRaw | ConvertFrom-Json
if ($appsJson.result -and $appsJson.result.Count -gt 0) {
    $appId = $appsJson.result[0].appId
    $sdkRaw = npx -y firebase-tools@latest apps:sdkconfig WEB $appId --project $projectId --json | ConvertFrom-Json
    if ($sdkRaw.result -and $sdkRaw.result.sdkConfig) {
        $cfgJson = $sdkRaw.result.sdkConfig | ConvertTo-Json -Depth 5
        Set-Content -Path ".\assets\firebase-config.js" -Value "window.SNBDS_FIREBASE_CONFIG = $cfgJson;" -Encoding UTF8
        Write-Host "Saved assets\firebase-config.js!" -ForegroundColor Green
    }
}

$liveUrl = "https://$projectId.web.app"
$sitemapXml = @"
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc>$liveUrl/</loc>
    <changefreq>daily</changefreq>
    <priority>1.0</priority>
  </url>
</urlset>
"@
Set-Content -Path ".\sitemap.xml" -Value $sitemapXml -Encoding UTF8

Write-Host "`n=== 5. Creating Cloud Firestore Database & Deploying Rules/Hosting ===" -ForegroundColor Cyan
npx -y firebase-tools@latest firestore:databases:create "(default)" --location="europe-west1" --project $projectId

npx -y firebase-tools@latest deploy --only auth,firestore,hosting --project $projectId
if ($LASTEXITCODE -ne 0) {
    Write-Host "Retrying deploy for firestore + hosting..." -ForegroundColor Yellow
    npx -y firebase-tools@latest deploy --only firestore,hosting --project $projectId
    if ($LASTEXITCODE -ne 0) {
        Write-Host "Deploy failed. See error above." -ForegroundColor Red
        exit 1
    }
}

Write-Host "`n=============================================" -ForegroundColor Green
Write-Host "LIVE WEBSITE LINK: https://$projectId.web.app" -ForegroundColor Green
Write-Host "=============================================" -ForegroundColor Green
