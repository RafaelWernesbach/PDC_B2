# TrabalhoB2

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
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run dev
php artisan serve
```

### 2. Python

Dentro de `Python_Processors`:

```powershell
python -m venv venv
.\venv\Scripts\Activate.ps1
pip install -r requirements.txt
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

- PHP 8.3+
- Node.js para Vite
- Java 21
- Python 3.11
- `sqlite-jdbc-3.53.1.0.jar` em `tools/`

## Observacoes arquiteturais

- O timezone padrao do projeto e `America/Sao_Paulo`.
- O realtime e o coletor de maquina usam arquitetura hibrida com PyFlink no miolo e SQLite nas bordas.
- O dashboard analitico e persistido como snapshot em `security_metrics`.
- Os jobs PyFlink usam lock de instancia unica para evitar concorrencia acidental no Windows.

## Documentacao recomendada

- [Ancora/doc.md](C:/dev/Faculdade/PDC/TrabalhoB2/Ancora/doc.md): arquitetura tecnica completa
- [Laravel_APP/README.md](C:/dev/Faculdade/PDC/TrabalhoB2/Laravel_APP/README.md): guia da aplicacao
- [Python_Processors/README.md](C:/dev/Faculdade/PDC/TrabalhoB2/Python_Processors/README.md): guia dos jobs Python
