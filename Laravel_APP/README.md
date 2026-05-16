# Laravel_APP

## Como rodar este modulo

Este diretorio pode ser entregue sem `vendor` e sem `node_modules`. Antes de abrir a aplicacao, essas dependencias precisam ser instaladas localmente.

O repositorio ja inclui os binarios Windows necessarios para esta parte:

- PHP em `../tools/php/php.exe`
- Node.js e npm em `../tools/Node/`
- Composer local em `./composer.phar`

Assim, se o professor nao tiver PHP, Node ou Composer instalados globalmente, pode usar os arquivos do proprio repositorio.

Requisitos minimos relacionados a este modulo:

- Java 21
- Python 3.11.x com o venv criado em `../Python_Processors/venv`

Passo a passo recomendado dentro de `Laravel_APP`:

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

Em um segundo terminal, ainda dentro de `Laravel_APP`, mantenha a fila ativa para uso da interface:

```powershell
..\tools\php\php.exe artisan queue:work
```

Observacoes importantes:

- Se houver Composer global, o comando equivalente e `composer install`.
- Se houver Node global, os comandos equivalentes sao `npm install` e `npm run build`.
- Se houver PHP global, os comandos equivalentes sao `php artisan serve` e `php artisan queue:work`.
- Para a geracao do dashboard pela interface funcionar corretamente, o `venv` de `Python_Processors` precisa existir e o Java 21 precisa estar disponivel.

Aplicacao Laravel principal do projeto. Este modulo concentra a interface web, o painel administrativo Filament, a persistencia em SQLite e a integracao com os processadores Python.

## Responsabilidades

- registrar eventos de seguranca
- persistir eventos, alertas e snapshots analiticos
- exibir dashboards e resources administrativos
- oferecer laboratorio de eventos para testes
- disparar o job PySpark que gera o dashboard consolidado

## Stack

- PHP 8.3+
- Laravel 13
- Filament 5
- Livewire 4
- Flux UI
- SQLite
- Vite
- Tailwind CSS 4

## Estrutura funcional

### Pages do Filament

- `SecurityMonitoring`: visao geral operacional dos eventos e alertas
- `SecurityAnalytics`: dashboard consolidado com cards, graficos e tabelas
- `MachinePerformanceMonitoring`: monitoramento da maquina com polling continuo

### Resources do Filament

- `SecurityEventsResource`: consulta detalhada dos eventos
- `SecurityAlertsResource`: consulta detalhada dos alertas
- `SecurityMetricsResource`: consulta dos snapshots persistidos

### Services principais

- `SecurityEventLogger`: registra eventos da aplicacao em `security_events`
- `SecurityMonitoringService`: monta os dados operacionais do painel realtime
- `SecurityAnalyticsPySparkRunner`: executa o job PySpark pelo Laravel
- `SecurityAnalyticsSnapshotService`: camada de leitura e carga do snapshot salvo
- `SystemPerformanceMonitoringService`: monta os dados do dashboard de desempenho

## Fluxo de integracao com Python

1. O Laravel grava eventos em `security_events`.
2. O `realtime_processor.py` consome esses registros e escreve alertas em `security_alerts`.
3. O `system_metrics_collector.py` grava metricas da maquina em `system_performance_metrics`.
4. O usuario abre o dashboard de analytics no Filament.
5. Ao acionar `Gerar dashboard`, o Laravel executa o `pyspark_analytics_processor.py`.
6. O PySpark consolida os dados e salva um snapshot em `security_metrics`.
7. O Filament carrega o ultimo snapshot salvo e renderiza o dashboard.

## Modelo de dados principal

### `security_events`

Eventos brutos gerados pelo app.

Campos relevantes:

- `event_type`
- `status`
- `user_id`
- `ip`
- `endpoint`
- `http_method`
- `response_status`
- `metadata`
- `processed_at`
- `created_at`

Status comuns:

- `pending`
- `processing`
- `processed`
- `failed`

### `security_alerts`

Alertas derivados do processamento realtime.

Campos relevantes:

- `alert_type`
- `severity`
- `title`
- `message`
- `source_event_id`
- `metadata`
- `created_at`

### `security_metrics`

Snapshots consolidados do dashboard de analytics.

Campos relevantes:

- `metric_type`
- `metric_key`
- `metric_value`
- `period_start`
- `period_end`
- `metadata`
- `created_at`

### `system_performance_metrics`

Amostras de desempenho da maquina.

Campos relevantes:

- `cpu_percent`
- `memory_percent`
- `disk_percent`
- `network_bytes_sent`
- `network_bytes_received`
- `process_count`
- `load_average`
- `pressure_level`
- `collected_at`

## Laboratorio de eventos

Existe uma tela de testes para gerar eventos de forma controlada.

Ela permite:

- escolher o tipo de evento
- selecionar metodo HTTP
- escolher codigo de retorno
- definir endpoint
- disparar multiplos requests no mesmo lote

Esse laboratorio ajuda a alimentar o pipeline realtime e a validar o painel sem depender apenas do trafego normal da aplicacao.

## Setup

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

Fila em outro terminal:

```powershell
..\tools\php\php.exe artisan queue:work
```

Se o SQLite ainda nao existir:

```powershell
New-Item database\\database.sqlite -ItemType File
php artisan migrate
```

## Variaveis e configuracao importantes

- `.env`: configuracao principal da aplicacao
- `config/app.php`: timezone e opcoes gerais
- `config/security_analytics.php`: caminhos e runtime do job PySpark

Pontos importantes:

- o timezone da aplicacao deve permanecer em `America/Sao_Paulo`
- o runner do PySpark depende do Python do venv em `Python_Processors`
- o job batch tambem depende do `sqlite-jdbc.jar` em `tools/`

## Execucao dos dashboards

### Painel administrativo

O painel Filament centraliza:

- monitoramento de seguranca
- analytics consolidado
- metricas de desempenho da maquina
- atalhos para o laboratorio de eventos

### Dashboard de analytics

O dashboard mostra o ultimo snapshot salvo. Quando o usuario manda gerar novamente:

- o Laravel chama o runner Python
- o job PySpark recalcula o intervalo selecionado
- o snapshot atual e substituido
- a tela recarrega os novos dados

### Dashboard de desempenho da maquina

Esse dashboard depende do coletor Python em execucao. Sem ele, a tela abre, mas nao tera amostras recentes para exibir.

## Desenvolvimento e manutencao

Comandos uteis:

```powershell
..\tools\php\php.exe artisan serve
..\tools\php\php.exe artisan queue:work
..\tools\php\php.exe artisan migrate
..\tools\php\php.exe artisan optimize:clear
..\tools\php\php.exe artisan route:list
..\tools\php\php.exe artisan test
..\tools\Node\npm.cmd run build
```

## Documentacao relacionada

- [../README.md](C:/dev/Faculdade/PDC/TrabalhoB2/README.md)
- [../Ancora/doc.md](C:/dev/Faculdade/PDC/TrabalhoB2/Ancora/doc.md)
- [../Python_Processors/README.md](C:/dev/Faculdade/PDC/TrabalhoB2/Python_Processors/README.md)
