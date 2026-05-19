Set-StrictMode -Version Latest
$ErrorActionPreference = "Stop"

function Write-Step {
    param([string]$Message)

    Write-Host ""
    Write-Host "==> $Message" -ForegroundColor Cyan
}

function Invoke-CheckedCommand {
    param(
        [string]$Exe,
        [string[]]$CommandArgs,
        [string]$FailureMessage
    )

    & $Exe @CommandArgs

    if ($LASTEXITCODE -ne 0) {
        throw $FailureMessage
    }
}

function Resolve-PythonCommand {
    $candidates = @(
        [pscustomobject]@{ Exe = "py"; CommandArgs = @("-3.11") },
        [pscustomobject]@{ Exe = "py"; CommandArgs = @("-3.12") },
        [pscustomobject]@{ Exe = "python"; CommandArgs = @() }
    )

    foreach ($candidate in $candidates) {
        $command = Get-Command $candidate.Exe -ErrorAction SilentlyContinue
        if ($null -ne $command) {
            $versionOutput = & $candidate.Exe @($candidate.CommandArgs + @("--version")) 2>&1

            if ($LASTEXITCODE -eq 0) {
                $versionText = ($versionOutput | Out-String).Trim()

                if ($versionText -match '^Python 3\.(11|12)(\.\d+)?$') {
                    return $candidate
                }
            }
        }
    }

    throw "Nao encontrei um Python global 3.11 ou 3.12 funcional. Instale-o globalmente e garanta que ele esteja disponivel no PATH ou no launcher 'py'."
}

$repoRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$pythonRoot = Join-Path $repoRoot "Python_Processors"
$venvPython = Join-Path $pythonRoot "venv\Scripts\python.exe"
$requirementsFile = Join-Path $pythonRoot "requirements.txt"

if (-not (Test-Path $pythonRoot)) {
    throw "Nao encontrei o diretorio Python_Processors em '$pythonRoot'."
}

if (-not (Test-Path $requirementsFile)) {
    throw "Nao encontrei o arquivo requirements.txt em '$requirementsFile'."
}

$pythonCommand = Resolve-PythonCommand
$pythonExe = $pythonCommand.Exe
$pythonArgs = $pythonCommand.CommandArgs

Push-Location $pythonRoot

try {
    Write-Step "Criando venv em Python_Processors\\venv"
    Invoke-CheckedCommand -Exe $pythonExe -CommandArgs ($pythonArgs + @("-m", "venv", "venv")) -FailureMessage "Falha ao criar o venv. Instale um Python global 3.11 ou 3.12 funcional e tente novamente."

    if (-not (Test-Path $venvPython)) {
        throw "O venv nao foi criado corretamente. Nao encontrei '$venvPython'."
    }

    Write-Step "Atualizando pip no venv"
    Invoke-CheckedCommand -Exe $venvPython -CommandArgs @("-m", "pip", "install", "--upgrade", "pip") -FailureMessage "Falha ao atualizar o pip dentro do venv."

    Write-Step "Instalando dependencias do requirements.txt"
    Invoke-CheckedCommand -Exe $venvPython -CommandArgs @("-m", "pip", "install", "-r", "requirements.txt") -FailureMessage "Falha ao instalar as dependencias Python."

    Write-Step "Setup Python concluido."
}
finally {
    Pop-Location
}
