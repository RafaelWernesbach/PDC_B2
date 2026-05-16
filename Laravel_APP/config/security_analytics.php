<?php

$projectRoot = dirname(__DIR__, 2);
$pythonProcessorsRoot = $projectRoot . DIRECTORY_SEPARATOR . 'Python_Processors';
$toolsRoot = $projectRoot . DIRECTORY_SEPARATOR . 'tools';

return [
    'python_binary' => env(
        'SECURITY_ANALYTICS_PYTHON',
        $pythonProcessorsRoot . DIRECTORY_SEPARATOR . 'venv' . DIRECTORY_SEPARATOR . 'Scripts' . DIRECTORY_SEPARATOR . 'python.exe',
    ),
    'script_path' => env(
        'SECURITY_ANALYTICS_SCRIPT',
        $pythonProcessorsRoot . DIRECTORY_SEPARATOR . 'pyspark_analytics_processor.py',
    ),
    'sqlite_jdbc_jar' => env(
        'SECURITY_ANALYTICS_SQLITE_JDBC_JAR',
        $toolsRoot . DIRECTORY_SEPARATOR . 'sqlite-jdbc-3.53.1.0.jar',
    ),
    'db_path' => env(
        'SECURITY_ANALYTICS_DB_PATH',
        database_path('database.sqlite'),
    ),
    'spark_master' => env('SECURITY_ANALYTICS_SPARK_MASTER', 'local[*]'),
    'timeout_seconds' => (int) env('SECURITY_ANALYTICS_TIMEOUT', 240),
    'working_directory' => env('SECURITY_ANALYTICS_WORKDIR', $projectRoot),
    'java_home' => env('SECURITY_ANALYTICS_JAVA_HOME', env('JAVA_HOME')),
];
