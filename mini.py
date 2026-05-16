from pyflink.datastream import StreamExecutionEnvironment
from pyflink.common import Types


def parse_event(line):
    event_type, ip, status_code = line.split(",")

    return (
        event_type,
        ip,
        int(status_code)
    )


def is_suspicious(event):
    event_type, ip, status_code = event

    return event_type in ["LOGIN_FAILED", "ACCESS_DENIED", "RATE_LIMIT"] or status_code >= 400


def to_ip_count(event):
    event_type, ip, status_code = event

    return (ip, 1)


env = StreamExecutionEnvironment.get_execution_environment()
env.set_parallelism(2)

stream = env.from_collection(
    collection=[
        "LOGIN_FAILED,192.168.0.10,401",
        "LOGIN_FAILED,192.168.0.10,401",
        "ACCESS_DENIED,192.168.0.20,403",
        "REQUEST,192.168.0.30,200",
        "RATE_LIMIT,192.168.0.10,429",
    ],
    type_info=Types.STRING()
)

resultado = (
    stream
    .map(
        parse_event,
        output_type=Types.TUPLE([
            Types.STRING(),
            Types.STRING(),
            Types.INT()
        ])
    )
    .filter(is_suspicious)
    .map(
        to_ip_count,
        output_type=Types.TUPLE([
            Types.STRING(),
            Types.INT()
        ])
    )
    .key_by(lambda event: event[0])
    .sum(1)
)

resultado.print()

env.execute("Exemplo Minimo PyFlink")