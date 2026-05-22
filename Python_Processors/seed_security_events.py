#!/usr/bin/env python3
from __future__ import annotations

import argparse
import json
import random
import sqlite3
from datetime import datetime, timedelta
from pathlib import Path
from typing import Any

EVENT_TYPES = [
    'LOGIN_SUCCESS',
    'LOGIN_FAILED',
    'LOGOUT',
    'PASSWORD_RESET',
    'REQUEST',
    'ACCESS_DENIED',
    'RATE_LIMIT',
    'ADMIN_ACCESS',
    'BRUTE_FORCE',
    'FLOOD_DETECTED',
    'SCANNER_DETECTED',
    'ANOMALOUS_BEHAVIOR',
]

# Distribuição padrão realista (em %)
DEFAULT_DISTRIBUTION = {
    'REQUEST': 40,           # 40% - eventos normais
    'LOGIN_SUCCESS': 15,     # 15% - logins bem-sucedidos
    'LOGIN_FAILED': 12,      # 12% - falhas de login
    'LOGOUT': 8,             # 8% - logouts
    'ACCESS_DENIED': 10,     # 10% - acesso negado
    'RATE_LIMIT': 8,         # 8% - rate limit
    'PASSWORD_RESET': 2,     # 2% - reset de senha
    'ADMIN_ACCESS': 2,       # 2% - acesso admin
    'BRUTE_FORCE': 1,        # 1% - brute force
    'FLOOD_DETECTED': 1,     # 1% - flood
    'SCANNER_DETECTED': 0.5, # 0.5% - scanner
    'ANOMALOUS_BEHAVIOR': 0.5,  # 0.5% - anomalia
}

STATUS_CODE_MAP = {
    'LOGIN_FAILED': 401,
    'ACCESS_DENIED': 403,
    'RATE_LIMIT': 429,
    'FLOOD_DETECTED': 429,
    'BRUTE_FORCE': 429,
    'SCANNER_DETECTED': 200,
    'ANOMALOUS_BEHAVIOR': 200,
}

METHOD_MAP = {
    'LOGIN_SUCCESS': 'POST',
    'LOGIN_FAILED': 'POST',
    'LOGOUT': 'POST',
    'PASSWORD_RESET': 'POST',
}

USER_AGENTS = [
    'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36',
    'Mozilla/5.0 (Macintosh; Intel Mac OS X 13_5_2) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15',
    'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36',
    'curl/8.5.0',
    'PostmanRuntime/7.33.0',
    'Apache-HttpClient/4.5.13',
]

ENDPOINT_TEMPLATE = 'security-event-lab/{event_type}'

DEFAULT_DB_PATH = Path(__file__).resolve().parent.parent / 'Laravel_APP' / 'database' / 'database.sqlite'


def generate_unique_ips(count: int) -> list[str]:
    """Gera uma lista de IPs únicos aleatórios."""
    ips = set()
    while len(ips) < count:
        ip = '.'.join(str(random.randint(1, 254)) for _ in range(4))
        ips.add(ip)
    return list(ips)


def random_datetime(start: datetime, end: datetime) -> datetime:
    delta = end - start
    seconds = random.randint(0, int(delta.total_seconds()))
    return start + timedelta(seconds=seconds)


def build_event(event_type: str, created_at: datetime, ip_pool: list[str]) -> tuple[Any, ...]:
    return (
        event_type,
        None,
        random.choice(ip_pool),
        ENDPOINT_TEMPLATE.format(event_type=event_type.lower()),
        METHOD_MAP.get(event_type, 'GET'),
        STATUS_CODE_MAP.get(event_type, 200),
        random.choice(USER_AGENTS),
        json.dumps({
            'source': 'seed_security_events',
            'generated_at': created_at.isoformat(),
            'transaction_id': f'tx-{random.randint(100000, 999999)}',
        }),
        'pending',
        None,
        created_at.isoformat(sep=' '),
    )


def generate_events_by_distribution(
    count: int,
    distribution: dict[str, float],
    ip_pool: list[str],
    start: datetime,
    end: datetime,
) -> list[tuple[Any, ...]]:
    """Gera eventos respeitando uma distribuição de %.
    
    Args:
        count: Total de eventos a gerar
        distribution: Dict com event_type -> % (não precisa somar 100% exato)
        ip_pool: Lista de IPs para reutilizar
        start: Data inicial
        end: Data final
    
    Returns:
        Lista de tuplas de eventos prontos para INSERT
    """
    # Normaliza distribuição para garantir que soma 100%
    total_percent = sum(distribution.values())
    normalized_dist = {k: (v / total_percent) * 100 for k, v in distribution.items()}
    
    events = []
    event_types = list(normalized_dist.keys())
    
    for _ in range(count):
        # Escolhe evento type baseado em distribuição
        event_type = random.choices(
            event_types,
            weights=[normalized_dist[t] for t in event_types],
            k=1,
        )[0]
        
        created_at = random_datetime(start, end)
        event = build_event(event_type, created_at, ip_pool)
        events.append(event)
    
    return events


def insert_events(db_path: Path, events: list[tuple[Any, ...]], batch_size: int = 5000) -> None:
    connection = sqlite3.connect(str(db_path))
    try:
        cursor = connection.cursor()
        cursor.execute('PRAGMA foreign_keys = ON')
        cursor.executemany(
            '''
            INSERT INTO security_events (
                event_type,
                user_id,
                ip,
                endpoint,
                method,
                status_code,
                user_agent,
                metadata,
                status,
                processed_at,
                created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ''',
            events,
        )
        connection.commit()
    finally:
        connection.close()


def parse_distribution(dist_str: str) -> dict[str, float]:
    """Parseia string de distribuição no formato EVENT_TYPE=50,OTHER_TYPE=30"""
    dist = {}
    try:
        for pair in dist_str.split(','):
            event_type, percent = pair.strip().split('=')
            dist[event_type.strip()] = float(percent.strip())
        return dist
    except ValueError:
        raise ValueError(f'Formato inválido: {dist_str}. Use: EVENT_TYPE=50,OTHER=30')


def compute_request_fixed_random_rest(request_share: float = 60.0) -> dict[str, float]:
    """Cria uma distribuição onde `REQUEST` ocupa `request_share` porcento fixos
    e os outros event types recebem uma divisão aleatória dos restantes.
    """
    others = [t for t in EVENT_TYPES if t != 'REQUEST']
    remaining = max(0.0, 100.0 - float(request_share))

    # Gera pesos aleatórios (reprodutíveis se random.seed() foi chamado)
    raw = [random.random() for _ in others]
    total = sum(raw)
    if total == 0:
        # fallback para divisão uniforme
        weights = [1.0 for _ in others]
        total = len(others)
    else:
        weights = raw

    dist: dict[str, float] = {'REQUEST': float(request_share)}
    for t, w in zip(others, weights):
        dist[t] = (w / total) * remaining

    return dist


def main() -> None:
    parser = argparse.ArgumentParser(
        description='Popula SQLite com eventos realistas usando distribuição configurável.',
        formatter_class=argparse.RawDescriptionHelpFormatter,
        epilog='''
Exemplos:

  # 1M eventos, 100 IPs únicos, distribuição padrão realista
  python seed_security_events.py --count 1000000 --unique-ips 100

  # 500k eventos, 50 IPs, intervalo de 90 dias
  python seed_security_events.py --count 500000 --unique-ips 50 --days 90

  # Distribuição customizada (80% REQUEST, 15% LOGIN_FAILED, 5% BRUTE_FORCE)
  python seed_security_events.py --count 100000 \\
    --unique-ips 50 \\
    --distribution "REQUEST=80,LOGIN_FAILED=15,BRUTE_FORCE=5"
        ''',
    )
    parser.add_argument('--db-path', type=Path, default=DEFAULT_DB_PATH, help='Caminho para o SQLite do Laravel.')
    parser.add_argument('--count', type=int, default=100000, help='Quantidade total de eventos a inserir.')
    parser.add_argument('--unique-ips', type=int, default=50, help='Número de IPs únicos a gerar (padrão: 50).')
    parser.add_argument('--days', type=int, default=30, help='Intervalo em dias para distribuir timestamps (padrão: 30).')
    parser.add_argument(
        '--distribution',
        type=str,
        default=None,
        help='Distribuição customizada (ex: "REQUEST=60,LOGIN_FAILED=20,BRUTE_FORCE=20"). Se não informar, usa padrão realista.',
    )
    parser.add_argument('--batch-size', type=int, default=5000, help='Tamanho do lote para INSERT em batch.')
    parser.add_argument('--seed', type=int, default=None, help='Semente aleatória para reprodutibilidade.')
    args = parser.parse_args()

    if args.count <= 0:
        raise ValueError('--count deve ser > 0')
    if args.unique_ips <= 0:
        raise ValueError('--unique-ips deve ser > 0')
    if args.days <= 0:
        raise ValueError('--days deve ser > 0')

    if args.seed is not None:
        random.seed(args.seed)

    # Usa distribuição customizada ou padrão: REQUEST fixo 60% e demais recebem aleatoriamente os 40% restantes
    if args.distribution:
        distribution = parse_distribution(args.distribution)
    else:
        distribution = compute_request_fixed_random_rest(request_share=60.0)

    print(f'[seed] Gerando {args.count} eventos com {args.unique_ips} IPs únicos...')
    print(f'[seed] Distribuição: {", ".join(f"{k}={v}%" for k, v in sorted(distribution.items(), key=lambda x: x[1], reverse=True)[:5])}...')
    
    # Gera IPs únicos
    ip_pool = generate_unique_ips(args.unique_ips)
    print(f'[seed] Gerados {len(ip_pool)} IPs únicos')

    # Gera eventos
    now = datetime.now()
    start = now - timedelta(days=args.days)
    events = generate_events_by_distribution(args.count, distribution, ip_pool, start, now)
    print(f'[seed] Gerados {len(events)} eventos')

    # Insere em banco
    insert_events(args.db_path, events, batch_size=args.batch_size)
    print(f'✓ Inseridos {len(events)} eventos em {args.db_path}')


if __name__ == '__main__':
    main()
