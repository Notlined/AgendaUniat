# Agenda Uniateneu

Sistema próprio de agenda com calendário mensal, eventos, participantes e permissões de visualização/edição.

## Requisitos

- PHP 8.1+
- MySQL 8/MariaDB
- Extensão PHP `pdo_mysql`
- Apache ou servidor PHP embutido

## Banco de dados

O banco esperado é `agenda_db` em `127.0.0.1:3306`.

Opções:

1. Importe `sql/schema.sql` pelo phpMyAdmin em `localhost/phpmyadmin`.
2. Crie um usuário de aplicação no phpMyAdmin e informe seus dados pelas variáveis de ambiente.

Exemplo para o servidor PHP embutido:

```bash
DB_HOST=127.0.0.1 DB_PORT=3306 DB_NAME=agenda_db DB_USER=agenda_app DB_PASSWORD='senha' php -S 127.0.0.1:8000 -t public
```

Depois abra `http://127.0.0.1:8000`.

Exemplo SQL para criar o usuário:

```sql
CREATE USER IF NOT EXISTS 'agenda_app'@'localhost' IDENTIFIED BY 'troque_esta_senha';
GRANT ALL PRIVILEGES ON agenda_db.* TO 'agenda_app'@'localhost';
FLUSH PRIVILEGES;
```

## E-mail

As notificações são exibidas dentro do sistema. Para enviar convites por e-mail no Linux, configure o serviço `mail`/SMTP do servidor. O remetente pode ser definido pela variável `MAIL_FROM`.

Sem SMTP configurado, o aplicativo registra falhas no log do PHP, mas continua operando.

## Permissões

- Proprietário: controla e exclui o evento.
- Editor: altera o evento e gerencia participantes.
- Visualizador: apenas visualiza o evento.

O convite só aceita alterações após o participante entrar em uma conta cujo e-mail corresponda ao convite.
