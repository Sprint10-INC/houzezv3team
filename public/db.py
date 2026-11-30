import os
from pathlib import Path
import pymysql
from pymysql.cursors import DictCursor


def carregar_env(caminho: str = ".env") -> None:
    arquivo = Path(__file__).resolve().parent / caminho
    if not arquivo.is_file():
        raise FileNotFoundError(f"Arquivo {caminho} não encontrado.")

    for linha in arquivo.read_text(encoding="utf-8").splitlines():
        linha = linha.strip()
        if not linha or linha.startswith("#") or "=" not in linha:
            continue
        chave, valor = linha.split("=", 1)
        chave = chave.strip()
        valor = valor.strip().strip('"').strip("'")
        os.environ.setdefault(chave, valor)


def conectar_banco() -> pymysql.connections.Connection:
    carregar_env()
    return pymysql.connect(
        host=os.getenv("DB_HOST", "localhost"),
        port=int(os.getenv("DB_PORT", "3306")),
        user=os.getenv("DB_USERNAME", ""),
        password=os.getenv("DB_PASSWORD", ""),
        database=os.getenv("DB_DATABASE", ""),
        charset=os.getenv("DB_CHARSET", "utf8mb4"),
        cursorclass=DictCursor,
        autocommit=False,
    )