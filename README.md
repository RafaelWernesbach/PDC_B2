# TrabalhoB2

## Como rodar

Este repositorio pode ser entregue sem `Python_Processors/venv`, `Laravel_APP/vendor` e `Laravel_APP/node_modules`. Essas pastas precisam ser criadas localmente antes da execucao.

O repositorio ja inclui binarios Windows de PHP e Node:

- `tools/php/php.exe` (`PHP 8.5.6`)
- `tools/Node/node.exe` (`Node.js 24.15.0`)
- `tools/Node/npm.cmd` (`npm 11.12.1`)

Se preferir, pode usar esses binarios do proprio repositorio. Para instalar as dependencias PHP do Laravel, tambem ja existe `Laravel_APP/composer.phar`, entao nao e obrigatorio ter Composer instalado globalmente.

Requisitos minimos para rodar tudo:

- Java 21
- Python 3.11.x ou 3.12.x instalado globalmente
- PowerShell no Windows

Scripts de setup na raiz:

- `.\setup_python.ps1`: usa um Python global 3.11 ou 3.12, cria `Python_Processors\venv` e instala as dependencias do `requirements.txt`
- `.\setup_laravel.ps1`: instala dependencias do Laravel, executa `npm run build`, roda `php artisan migrate` e sobe `php artisan serve`

Fluxo recomendado com os scripts:

```powershell
.\setup_python.ps1
.\setup_laravel.ps1
```

Se quiser apenas preparar o Laravel sem subir o servidor:

```powershell
.\setup_laravel.ps1 -SkipServe
```

Passo a passo recomendado a partir da raiz do projeto:

```powershell
cd .\Python_Processors
python -m venv venv
.\venv\Scripts\python.exe -m pip install --upgrade pip
.\venv\Scripts\python.exe -m pip install -r requirements.txt

cd ..\Laravel_APP
if (!(Test-Path .env)) { Copy-Item .env.example .env }
..\tools\php\php.exe .\composer.phar install
..\tools\Node\npm.cmd install
..\tools\Node\npm.cmd run build
if (!(Test-Path .\database\database.sqlite)) { New-Item .\database\database.sqlite -ItemType File | Out-Null }
..\tools\php\php.exe artisan migrate
..\tools\php\php.exe artisan serve
```

Em um segundo terminal, deixe a fila do Laravel ativa para os fluxos da interface:

```powershell
cd .\Laravel_APP
..\tools\php\php.exe artisan queue:work
```

Em outro terminal, rode os processadores Python:

```powershell
cd .\Python_Processors
.\venv\Scripts\python.exe .\realtime_processor.py
.\venv\Scripts\python.exe .\system_metrics_collector.py
```

Se quiser validar manualmente o job batch do Spark:

```powershell
cd .\Python_Processors
.\venv\Scripts\python.exe .\pyspark_analytics_processor.py --dry-run
```

Se o ambiente ja tiver PHP, Composer e Node instalados globalmente, os equivalentes sao `composer install`, `npm install`, `npm run build`, `php artisan serve` e `php artisan queue:work`.

Projeto de monitoramento, observabilidade e analytics que combina Laravel, Filament, SQLite, PyFlink e PySpark.

## Visao geral

O sistema foi dividido em tres trilhas principais:

1. processamento de eventos de seguranca em tempo quase real
2. analytics batch para consolidacao de dashboards
3. monitoramento de desempenho da maquina

O Laravel gera e persiste os eventos brutos. Os processadores Python leem o mesmo banco SQLite, processam os dados e escrevem de volta alertas, snapshots analiticos e metricas de sistema para o painel administrativo.

## Stack

- Laravel 13
- Filament 5
- Livewire 4
- SQLite
- Python 3.11
- PyFlink 2.2.0
- PySpark 4.1.1
- Java 21
- `sqlite-jdbc-3.53.1.0.jar`

## Estrutura

```text
TrabalhoB2/
|- Ancora/
|  \- doc.md
|- Laravel_APP/
|  \- README.md
|- Python_Processors/
|  \- README.md
\- tools/
```

## Componentes principais

### Laravel_APP

Aplicacao principal responsavel por:

- registrar eventos de seguranca
- armazenar eventos, alertas e snapshots
- expor painel Filament
- oferecer laboratorio para disparo de eventos de teste
- acionar o job PySpark pelo botao de gerar dashboard

Documentacao especifica:

- [Laravel_APP/README.md](C:/dev/Faculdade/PDC/TrabalhoB2/Laravel_APP/README.md)

### Python_Processors

Diretorio com os jobs Python:

- `realtime_processor.py`: stream analytics com PyFlink para eventos de seguranca
- `system_metrics_collector.py`: coleta continua de metricas da maquina com PyFlink
- `pyspark_analytics_processor.py`: consolidacao batch com PySpark
- `flink_runtime.py`: runtime compartilhado dos jobs PyFlink

Documentacao especifica:

- [Python_Processors/README.md](C:/dev/Faculdade/PDC/TrabalhoB2/Python_Processors/README.md)

### Ancora

Documentacao tecnica mais detalhada:

- [Ancora/doc.md](C:/dev/Faculdade/PDC/TrabalhoB2/Ancora/doc.md)

## Fluxo resumido

1. O Laravel registra eventos em `security_events`.
2. O `realtime_processor.py` consome eventos `pending`, aplica regras de deteccao e grava alertas em `security_alerts`.
3. O `system_metrics_collector.py` coleta CPU, RAM, disco, rede e processos, gravando em `system_performance_metrics`.
4. O usuario abre o painel Filament para consultar eventos, alertas, metricas e dashboards.
5. Ao clicar em gerar dashboard, o Laravel executa o `pyspark_analytics_processor.py`.
6. O PySpark le eventos e alertas, consolida o intervalo selecionado e salva um snapshot em `security_metrics`.
7. O painel recarrega o ultimo snapshot salvo e exibe cards, graficos e tabelas.

## Bancos e tabelas

O projeto usa um SQLite compartilhado entre Laravel e Python.

Tabelas centrais:

- `security_events`: eventos brutos do pipeline de seguranca
- `security_alerts`: alertas gerados pelo processamento realtime
- `security_metrics`: snapshots analiticos consolidados
- `system_performance_metrics`: metricas de desempenho da maquina
- `users`: usuarios da aplicacao

## Quick start

### 1. Laravel

Dentro de `Laravel_APP`:

```powershell
if (!(Test-Path .env)) { Copy-Item .env.example .env }
..\tools\php\php.exe .\composer.phar install
..\tools\Node\npm.cmd install
..\tools\Node\npm.cmd run build
..\tools\php\php.exe artisan key:generate
if (!(Test-Path .\database\database.sqlite)) { New-Item .\database\database.sqlite -ItemType File | Out-Null }
..\tools\php\php.exe artisan migrate
..\tools\php\php.exe artisan serve
```

Em outro terminal:

```powershell
cd .\Laravel_APP
..\tools\php\php.exe artisan queue:work
```

### 2. Python

Dentro de `Python_Processors`:

```powershell
python -m venv venv
.\venv\Scripts\python.exe -m pip install --upgrade pip
.\venv\Scripts\python.exe -m pip install -r requirements.txt
```

### 3. Jobs

Realtime:

```powershell
.\Python_Processors\venv\Scripts\python.exe .\Python_Processors\realtime_processor.py
```

Metricas da maquina:

```powershell
.\Python_Processors\venv\Scripts\python.exe .\Python_Processors\system_metrics_collector.py
```

Analytics batch manual:

```powershell
.\Python_Processors\venv\Scripts\python.exe .\Python_Processors\pyspark_analytics_processor.py --dry-run
```

## Requisitos de ambiente

- Java 21
- Python 3.11.x
- PHP e Node podem ser usados a partir de `tools/`
- `Laravel_APP/composer.phar` pode ser usado no lugar de um Composer global
- `sqlite-jdbc-3.53.1.0.jar` em `tools/`


## Observacoes arquiteturais

- O timezone padrao do projeto e `America/Sao_Paulo`.
- O realtime e o coletor de maquina usam arquitetura hibrida com PyFlink no miolo e SQLite nas bordas.
- O dashboard analitico e persistido como snapshot em `security_metrics`.
- Os jobs PyFlink usam lock de instancia unica para evitar concorrencia acidental no Windows.

## Documentacao recomendada

- [Laravel_APP/README.md](C:/dev/Faculdade/PDC/TrabalhoB2/Laravel_APP/README.md): guia da aplicacao
- [Python_Processors/README.md](C:/dev/Faculdade/PDC/TrabalhoB2/Python_Processors/README.md): guia dos jobs Python
