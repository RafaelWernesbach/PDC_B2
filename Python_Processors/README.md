# Python Processors

## Como rodar este modulo

Este diretorio pode ser entregue sem `venv`. Antes de executar qualquer processor, crie o ambiente virtual localmente e instale as dependencias.

Requisitos minimos:

- Python 3.11.x ou 3.12.x
- Java 21+
- `..\tools\sqlite-jdbc-3.53.1.0.jar`

Passo a passo recomendado dentro de `Python_Processors`:

```powershell
python -m venv venv
.\venv\Scripts\python.exe -m pip install --upgrade pip
.\venv\Scripts\python.exe -m pip install -r requirements.txt
```

Execucao dos jobs principais:

```powershell
.\venv\Scripts\python.exe .\realtime_processor.py
.\venv\Scripts\python.exe .\system_metrics_collector.py
```

Execucao manual do analytics batch:

```powershell
.\venv\Scripts\python.exe .\pyspark_analytics_processor.py --dry-run
```

Observacoes importantes:

- O Laravel espera encontrar o Python deste modulo em `Python_Processors\venv\Scripts\python.exe`.
- Para o Spark funcionar com SQLite, o JDBC ja esta no repositorio em `tools/sqlite-jdbc-3.53.1.0.jar`.
- Se for gerar o dashboard pela interface do Laravel, este `venv` precisa existir antes.

Este diretorio concentra os processadores Python usados pelo projeto para stream analytics, observabilidade da maquina e analytics batch.

## Arquivos principais

- `realtime_processor.py`: processador de eventos de seguranca em tempo quase real com PyFlink
- `system_metrics_collector.py`: coletor de metricas da maquina com PyFlink
- `pyspark_analytics_processor.py`: processador batch com PySpark para gerar o snapshot analitico do dashboard
- `flink_runtime.py`: runtime compartilhado entre os jobs PyFlink
- `requirements.txt`: dependencias Python do venv

Todos os scripts usam o mesmo banco SQLite do Laravel:

- `Laravel_APP/database/database.sqlite`

## Stack

- Python 3.11 no venv local
- `apache-flink==2.2.0`
- `pyspark==4.1.1`
- `psutil>=5.9`
- `tzdata>=2025.1`
- Java 21
- `sqlite-jdbc-3.53.1.0.jar` em `tools/`

## Estrutura

```text
Python_Processors/
|- flink_runtime.py
|- realtime_processor.py
|- system_metrics_collector.py
|- pyspark_analytics_processor.py
|- requirements.txt
|- README.md
\- venv/
```

## Instalacao

Dentro de `Python_Processors`:

```powershell
python -m venv venv
.\venv\Scripts\python.exe -m pip install --upgrade pip
.\venv\Scripts\python.exe -m pip install -r requirements.txt
```

Se preferir sem ativar o venv:

```powershell
.\venv\Scripts\python.exe -m pip install -r requirements.txt
```

## Dependencias

Dependencias atuais em `requirements.txt`:

- `pyspark==4.1.1`
- `apache-flink==2.2.0`
- `tzdata>=2025.1`
- `psutil>=5.9`

Observacao importante:

- o driver JDBC do SQLite nao vem por `pip`
- para o PySpark funcionar com SQLite, o projeto precisa de um `sqlite-jdbc.jar`

## Timezone

Os scripts usam `America/Sao_Paulo`.

No Windows, `tzdata` ajuda a garantir que `ZoneInfo("America/Sao_Paulo")` funcione dentro do venv.

## Runtime compartilhado do PyFlink

O arquivo `flink_runtime.py` concentra utilitarios usados pelos jobs continuos:

- resolucao do `PROJECT_ROOT`
- caminho padrao do SQLite
- timezone da aplicacao
- conexao SQLite com:
  - `journal_mode=WAL`
  - `busy_timeout=5000`
- `SingleInstanceGuard` para evitar duas instancias concorrentes do mesmo job
- configuracao do `StreamExecutionEnvironment`

Tambem foram ajustados:

- `python.fn-execution.bundle.size = 1`
- `python.fn-execution.bundle.time = 1000`

Isso reduz buffering excessivo no PyFlink local.

## Realtime processor

O `realtime_processor.py` consome registros de `security_events` e gera alertas em `security_alerts`.

### O que ele faz

- busca eventos com `status = pending`
- faz `claim` para `processing`
- grava no metadata:
  - `processor_claimed_at`
  - `processor_claimed_by`
- processa regras de deteccao com PyFlink
- grava alertas em `security_alerts`
- marca o evento como `processed`
- em falha, marca `failed`

### Regras atuais

- `LOGIN_FAILED`:
  - mantem estado em janela de 5 minutos
  - com 5 ou mais falhas, gera `BRUTE_FORCE`
  - severidade `high`
- `RATE_LIMIT`:
  - gera `FLOOD_DETECTED`
  - severidade `medium`
- `ACCESS_DENIED`:
  - gera `ACCESS_DENIED`
  - severidade `low`

### Recuperacao de eventos presos

Se um job cair no meio, eventos podem ficar em `processing`.

O processor tenta recuperar eventos stale:

- verifica `status = processing`
- ignora eventos da propria instancia atual
- devolve para `pending` se passaram do timeout

Argumento relacionado:

- `--stale-after-seconds`

### Modo continuo

O realtime agora drena varios batches dentro do mesmo job antes de encerrar o ciclo:

1. abre um ciclo PyFlink
2. faz claim de varios batches ate esvaziar o backlog atual
3. persiste alertas e updates em lote no SQLite
4. encerra o ciclo
5. abre o proximo apenas quando necessario

Isso reduz bastante o custo de startup quando ha backlog grande no SQLite.

### Execucao

Execucao continua:

```powershell
.\venv\Scripts\python.exe .\realtime_processor.py
```

Execucao de um unico ciclo:

```powershell
.\venv\Scripts\python.exe .\realtime_processor.py --once
```

Exemplo com parametros:

```powershell
.\venv\Scripts\python.exe .\realtime_processor.py --batch-size 5000 --flush-batch-size 2000 --parallelism 8 --poll-interval 0.1 --stale-after-seconds 30 --python-worker-mode process
```

### Parametros

- `--db-path`
- `--poll-interval`
- `--batch-size`
- `--flush-batch-size`
- `--stale-after-seconds`
- `--parallelism`
- `--python-worker-mode`
- `--once`

## System metrics collector

O `system_metrics_collector.py` coleta metricas da maquina e grava em `system_performance_metrics`.

### O que ele coleta

- CPU
- memoria RAM
- swap
- uso de disco
- leitura e gravacao de disco por segundo
- upload e download de rede por segundo
- load average
- quantidade de processos
- numero de cores
- horario de boot

### Enriquecimento

O coletor adiciona ao metadata:

- `pressure_level`
- `total_io_bytes_per_sec`
- `total_network_bytes_per_sec`

Regra atual de `pressure_level`:

- `>= 90` -> `critical`
- `>= 75` -> `high`
- `>= 60` -> `moderate`
- abaixo disso -> `normal`

### Persistencia

Cada amostra vai para `system_performance_metrics`.

Existe retencao por horas:

- padrao atual: `24`

### Modo continuo

Assim como o realtime, o coletor roda em ciclos curtos de PyFlink e usa lock de instancia unica.

### Execucao

Execucao continua:

```powershell
.\venv\Scripts\python.exe .\system_metrics_collector.py
```

Uma unica amostra:

```powershell
.\venv\Scripts\python.exe .\system_metrics_collector.py --once
```

Exemplo com parametros:

```powershell
.\venv\Scripts\python.exe .\system_metrics_collector.py --interval 2 --retention-hours 24
```

### Parametros

- `--db-path`
- `--interval`
- `--retention-hours`
- `--host-name`
- `--disk-path`
- `--once`

## PySpark analytics processor

O `pyspark_analytics_processor.py` gera o snapshot analitico que abastece o dashboard `SecurityAnalytics` do Filament.

### O que ele faz

- le `security_events`, `security_alerts` e `users`
- usa Spark JDBC para ler o SQLite
- filtra por intervalo
- calcula metricas globais
- monta graficos e rankings
- persiste um snapshot unico em `security_metrics`

### Snapshot salvo

Convencao atual:

- `metric_type = analysis_snapshot`
- `metric_key = security_dashboard`

O payload completo fica em `metadata`.

### Definicao de evento suspeito no batch

Hoje o PySpark considera suspeito:

- `LOGIN_FAILED`
- `RATE_LIMIT`
- `ACCESS_DENIED`
- `ADMIN_ACCESS`
- `PASSWORD_RESET`
- ou qualquer evento com `status_code >= error_status_threshold`

### Peso dos alertas no score

Os rankings usam pesos:

- `critical` -> `3.0`
- `high` -> `2.0`
- `medium` -> `1.5`
- outros -> `1.0`

### JDBC do SQLite

O processador batch precisa de um `sqlite-jdbc.jar`.

Pode ser fornecido por:

1. variavel de ambiente `SQLITE_JDBC_JAR`
2. argumento `--sqlite-jdbc-jar`

Exemplo:

```powershell
$env:SQLITE_JDBC_JAR="C:\dev\Faculdade\PDC\TrabalhoB2\tools\sqlite-jdbc-3.53.1.0.jar"
```

Ou:

```powershell
.\venv\Scripts\python.exe .\pyspark_analytics_processor.py --sqlite-jdbc-jar "..\tools\sqlite-jdbc-3.53.1.0.jar"
```

### Execucao

Execucao padrao:

```powershell
.\venv\Scripts\python.exe .\pyspark_analytics_processor.py
```

Dry run:

```powershell
.\venv\Scripts\python.exe .\pyspark_analytics_processor.py --dry-run
```

Imprimir payload:

```powershell
.\venv\Scripts\python.exe .\pyspark_analytics_processor.py --print-json
```

Exemplo com intervalo manual:

```powershell
.\venv\Scripts\python.exe .\pyspark_analytics_processor.py `
  --start-at "2026-05-13 00:00" `
  --end-at "2026-05-13 23:59" `
  --top-n 5 `
  --timeline-granularity hour `
  --error-status-threshold 400
```

### Parametros

- `--db-path`
- `--sqlite-jdbc-jar`
- `--start-at`
- `--end-at`
- `--top-n`
- `--timeline-granularity`
- `--error-status-threshold`
- `--spark-master`
- `--spark-app-name`
- `--dry-run`
- `--print-json`

## Integracao com o Laravel

### Realtime

Fluxo:

1. o Laravel grava eventos em `security_events`
2. o realtime consome eventos `pending`
3. o realtime grava alertas em `security_alerts`
4. o Laravel mostra eventos e alertas nos resources e no dashboard de monitoramento

### Analytics batch

Fluxo:

1. a pagina `SecurityAnalytics` abre mostrando o ultimo snapshot salvo
2. o botao `Gerar dashboard` chama o runner PHP
3. o runner executa `pyspark_analytics_processor.py`
4. o PySpark persiste um snapshot em `security_metrics`
5. o Laravel recarrega esse snapshot e atualiza os widgets

Arquivo de configuracao do runner:

- `Laravel_APP/config/security_analytics.php`

### Metricas da maquina

Fluxo:

1. o coletor grava amostras em `system_performance_metrics`
2. o service `SystemPerformanceMonitoringService` consulta as ultimas amostras
3. o Filament renderiza cards, graficos e tabela recente

## Execucao recomendada no dia a dia

Realtime:

```powershell
.\Python_Processors\venv\Scripts\python.exe .\Python_Processors\realtime_processor.py
```

Metricas da maquina:

```powershell
.\Python_Processors\venv\Scripts\python.exe .\Python_Processors\system_metrics_collector.py
```

Batch manual:

```powershell
.\Python_Processors\venv\Scripts\python.exe .\Python_Processors\pyspark_analytics_processor.py --dry-run
```

## Troubleshooting

### `ModuleNotFoundError`

Reinstale dependencias:

```powershell
.\venv\Scripts\python.exe -m pip install -r requirements.txt
```

### `ZoneInfoNotFoundError`

Garanta `tzdata`:

```powershell
.\venv\Scripts\python.exe -m pip install tzdata
```

### Erro pedindo `sqlite-jdbc.jar`

Defina:

- `SQLITE_JDBC_JAR`

ou passe:

- `--sqlite-jdbc-jar`

### Spark ou Flink nao sobem

Verifique:

- `java -version`
- compatibilidade do Java com os runtimes
- caminho correto do `python.exe` do venv

### Dashboard de metricas da maquina vazio

Confira:

1. se o coletor atual e a versao mais nova
2. se ha apenas uma instancia rodando
3. se `system_performance_metrics` esta recebendo linhas

### Eventos presos em `processing`

Confira:

1. se existe apenas uma instancia do realtime
2. se o timeout `--stale-after-seconds` nao esta muito baixo
3. se o processor atual e a versao com requeue seguro por instancia

## Observacoes finais

- Os jobs continuos usam arquitetura PyFlink hibrida: PyFlink real no processamento, SQLite local nas bordas.
- O batch usa PySpark real com leitura JDBC no Spark.
- O projeto foi ajustado para Windows, SQLite local e ambiente de desenvolvimento/estudo.
- Para uma visao mais completa da arquitetura do sistema inteiro, consulte [Ancora/doc.md](C:/dev/Faculdade/PDC/TrabalhoB2/Ancora/doc.md:1).
