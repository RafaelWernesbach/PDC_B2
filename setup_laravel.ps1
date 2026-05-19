param(
    [switch]$SkipServe
)

Set-StrictMode -Version Latest
$ErrorActionPreference = "Stop"

function Write-Step {
    param([string]$Message)

    Write-Host ""
    Write-Host "==> $Message" -ForegroundColor Cyan
}

function Resolve-LocalOrGlobalCommand {
    param(
        [string]$LocalPath,
        [string[]]$GlobalNames,
        [string]$Label
    )

    if (Test-Path $LocalPath) {
        return (Resolve-Path $LocalPath).Path
    }

    foreach ($name in $GlobalNames) {
        $command = Get-Command $name -ErrorAction SilentlyContinue
        if ($null -ne $command) {
            return $command.Source
        }
    }

    throw "Nao encontrei $Label. Verifique se ele existe no repositorio ou instalado no PATH."
}

$repoRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$laravelRoot = Join-Path $repoRoot "Laravel_APP"
$phpLocal = Join-Path $repoRoot "tools\php\php.exe"
$npmLocal = Join-Path $repoRoot "tools\Node\npm.cmd"
$composerPhar = Join-Path $laravelRoot "composer.phar"
$envFile = Join-Path $laravelRoot ".env"
$envExample = Join-Path $laravelRoot ".env.example"
$sqliteFile = Join-Path $laravelRoot "database\database.sqlite"

if (-not (Test-Path $laravelRoot)) {
    throw "Nao encontrei o diretorio Laravel_APP em '$laravelRoot'."
}

$phpExe = Resolve-LocalOrGlobalCommand -LocalPath $phpLocal -GlobalNames @("php") -Label "PHP"
$npmCmd = Resolve-LocalOrGlobalCommand -LocalPath $npmLocal -GlobalNames @("npm.cmd", "npm") -Label "npm"

if (-not (Test-Path $composerPhar)) {
    throw "Nao encontrei o arquivo composer.phar em '$composerPhar'."
}

Push-Location $laravelRoot

try {
    if (-not (Test-Path $envFile)) {
        Write-Step "Criando .env a partir de .env.example"
        Copy-Item $envExample $envFile
    }

    if (-not (Test-Path $sqliteFile)) {
        Write-Step "Criando database.sqlite"
        New-Item $sqliteFile -ItemType File | Out-Null
    }

    Write-Step "Instalando dependencias PHP com composer install"
    & $phpExe $composerPhar install

    Write-Step "Instalando dependencias Node com npm install"
    & $npmCmd install

    Write-Step "Gerando build de front-end com npm run build"
    & $npmCmd run build

    Write-Step "Executando migrations"
    & $phpExe artisan migrate

    if ($SkipServe) {
        Write-Step "Setup concluido. O projeto esta pronto para rodar com php artisan serve."
    }
    else {
        Write-Step "Iniciando php artisan serve"
        & $phpExe artisan serve
    }
}
finally {
    Pop-Location
}
