# Python Processors

Este diretório concentra os processadores Python do projeto:

- `realtime_processor.py`: processador contínuo inspirado em stream processing
- `pyspark_analytics_processor.py`: processador batch com PySpark para gerar o snapshot analítico consumido pelo dashboard Laravel

Os dois scripts usam o mesmo SQLite da aplicação Laravel em `Laravel_APP/database/database.sqlite`.

## Estrutura

```text
Python_Processors/
├── realtime_processor.py
├── pyspark_analytics_processor.py
├── requirements.txt
└── venv/                     # opcional, ambiente virtual local
```

## Requisitos

- Python 3.13 ou compatível
- dependências de `requirements.txt`
- Java 17+ instalado e disponível no PATH para o PySpark 4.1.1
- um `sqlite-jdbc.jar` para que o Spark consiga ler o SQLite via JDBC

## Instalação

Dentro de `Python_Processors`:

```powershell
python -m venv venv
.\venv\Scripts\activate
pip install -r requirements.txt
```

## Dependências Python

As dependências estão em [requirements.txt](C:/dev/Faculdade/PDC/TrabalhoB2/Python_Processors/requirements.txt:1):

- `pyspark==4.1.1`
- `tzdata>=2025.1`

`tzdata` é especialmente útil no Windows para evitar falhas com `ZoneInfo("America/Sao_Paulo")`.

## SQLite JDBC para o Spark

O processador batch não lê o banco com `sqlite3` no driver; ele usa leitura JDBC pelo Spark. Por isso, além do `pip install`, você precisa disponibilizar um jar JDBC do SQLite.

Você pode fazer isso de duas formas:

1. Definindo a variável de ambiente `SQLITE_JDBC_JAR`
2. Passando `--sqlite-jdbc-jar` ao executar o script

Exemplo em PowerShell:

```powershell
$env:SQLITE_JDBC_JAR="C:\caminho\para\sqlite-jdbc.jar"
```

Ou:

```powershell
.\venv\Scripts\python pyspark_analytics_processor.py --sqlite-jdbc-jar "C:\caminho\para\sqlite-jdbc.jar" --dry-run
```

Se o jar não estiver disponível, o script vai falhar com erro explícito informando essa ausência.

## Processador Realtime

O script [realtime_processor.py](C:/dev/Faculdade/PDC/TrabalhoB2/Python_Processors/realtime_processor.py:1) monitora a tabela `security_events`, processa eventos pendentes e grava alertas em `security_alerts`.

### O que ele faz hoje

- lê eventos com `status = pending`
- marca o evento como `processing`
- aplica regras simples de detecção
- grava alertas em `security_alerts`
- marca o evento como `processed` ou `failed`

### Execução

```powershell
.\venv\Scripts\python realtime_processor.py
```

### Observações

- o polling é contínuo
- o banco é acessado por `sqlite3`
- o processador usa timestamps em `America/Sao_Paulo`

## Processador Batch com PySpark

O script [pyspark_analytics_processor.py](C:/dev/Faculdade/PDC/TrabalhoB2/Python_Processors/pyspark_analytics_processor.py:1) gera o snapshot consolidado que abastece o dashboard analítico do Laravel.

### O que ele faz hoje

- lê `security_events`, `security_alerts` e `users` via Spark JDBC
- filtra por intervalo de datas
- calcula métricas globais
- monta gráficos e rankings
- persiste um snapshot único em `security_metrics`

### Snapshot salvo

O snapshot é salvo com:

- `metric_type = analysis_snapshot`
- `metric_key = security_dashboard`

O payload fica em `metadata` e é lido pela página analítica do Filament.

### Execução básica

Usando a variável de ambiente:

```powershell
$env:SQLITE_JDBC_JAR="C:\caminho\para\sqlite-jdbc.jar"
.\venv\Scripts\python pyspark_analytics_processor.py
```

Passando o jar na linha de comando:

```powershell
.\venv\Scripts\python pyspark_analytics_processor.py --sqlite-jdbc-jar "C:\caminho\para\sqlite-jdbc.jar"
```

### Dry run

Calcula o snapshot sem gravar no banco:

```powershell
.\venv\Scripts\python pyspark_analytics_processor.py --sqlite-jdbc-jar "C:\caminho\para\sqlite-jdbc.jar" --dry-run
```

### Imprimir o payload

```powershell
.\venv\Scripts\python pyspark_analytics_processor.py --sqlite-jdbc-jar "C:\caminho\para\sqlite-jdbc.jar" --print-json
```

### Exemplo com intervalo manual

```powershell
.\venv\Scripts\python pyspark_analytics_processor.py `
  --sqlite-jdbc-jar "C:\caminho\para\sqlite-jdbc.jar" `
  --start-at "2026-05-13 00:00" `
  --end-at "2026-05-13 23:59" `
  --top-n 5 `
  --timeline-granularity hour `
  --error-status-threshold 400
```

## Argumentos do processador batch

- `--db-path`: caminho do SQLite
- `--sqlite-jdbc-jar`: caminho do `sqlite-jdbc.jar`
- `--start-at`: início do intervalo
- `--end-at`: fim do intervalo
- `--top-n`: quantidade máxima nos rankings
- `--timeline-granularity`: `auto`, `hour` ou `day`
- `--error-status-threshold`: `400` ou `500`
- `--spark-master`: master do Spark, padrão `local[*]`
- `--spark-app-name`: nome da aplicação Spark
- `--dry-run`: calcula sem persistir
- `--print-json`: imprime o payload final

## Fluxo esperado com Laravel

1. O Laravel grava eventos em `security_events`
2. O `realtime_processor.py` consome eventos pendentes e gera alertas
3. O `pyspark_analytics_processor.py` roda sob demanda para consolidar histórico
4. O Laravel lê o último snapshot salvo em `security_metrics`

## Troubleshooting

### `ModuleNotFoundError: No module named 'pyspark'`

Instale as dependências:

```powershell
pip install -r requirements.txt
```

### `ZoneInfoNotFoundError`

Garanta que `tzdata` está instalado:

```powershell
pip install tzdata
```

### Erro pedindo `sqlite-jdbc.jar`

Defina `SQLITE_JDBC_JAR` ou passe `--sqlite-jdbc-jar`.

### Spark não sobe

Verifique:

- se o Java está instalado
- se `java -version` funciona no terminal
- se a versão do Java é compatível com o PySpark 4.1.1
- se o jar JDBC é compatível com sua instalação

## Observação final

O batch foi refatorado para usar Spark de verdade na leitura e nas agregações principais. Se a página Laravel for configurada para disparar esse script, ela deve sempre garantir que:

- o venv correto está sendo usado
- o `sqlite-jdbc.jar` está disponível
- o Java está acessível no ambiente do processo PHP
