export type SnippetLang =
  | 'node'
  | 'php'
  | 'python'
  | 'rust'
  | 'ruby'
  | 'java'
  | 'elixir'
  | 'psql'

export interface SnippetConnection {
  host: string
  port: number
  database: string
  role: string
  sslMode: string
  passwordPlaceholder?: string
}

export interface SnippetDefinition {
  id: SnippetLang
  label: string
  install?: string
  code: string
}

export function buildConnectionUri(conn: SnippetConnection): string {
  const pwd = conn.passwordPlaceholder ?? '<YOUR_PASSWORD>'
  return `postgresql://${conn.role}:${pwd}@${conn.host}:${conn.port}/${conn.database}?sslmode=${conn.sslMode}`
}

export function buildConnectionSnippets(conn: SnippetConnection): SnippetDefinition[] {
  const uri = buildConnectionUri(conn)
  const pwd = conn.passwordPlaceholder ?? '<YOUR_PASSWORD>'

  return [
    {
      id: 'node',
      label: 'Node.js / TS',
      install: 'pnpm add pg @types/pg',
      code: `import pg from 'pg'

const client = new pg.Client({
  connectionString: '${uri}',
})

await client.connect()
const res = await client.query('SELECT current_database(), current_user')
console.log(res.rows)
await client.end()`,
    },
    {
      id: 'php',
      label: 'PHP',
      code: `<?php

$pdo = new PDO(
    'pgsql:host=${conn.host};port=${conn.port};dbname=${conn.database};sslmode=${conn.sslMode}',
    '${conn.role}',
    '${pwd}',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

var_dump($pdo->query('SELECT current_database(), current_user')->fetch(PDO::FETCH_ASSOC));`,
    },
    {
      id: 'python',
      label: 'Python',
      install: 'pip install psycopg[binary]',
      code: `import psycopg

with psycopg.connect('${uri}') as conn:
    with conn.cursor() as cur:
        cur.execute('SELECT current_database(), current_user')
        print(cur.fetchone())`,
    },
    {
      id: 'rust',
      label: 'Rust',
      install: 'cargo add tokio tokio-postgres',
      code: `use tokio_postgres::NoTls;

#[tokio::main]
async fn main() -> Result<(), tokio_postgres::Error> {
    let (client, connection) = tokio_postgres::connect(
        "${uri}",
        NoTls,
    ).await?;
    tokio::spawn(async move { let _ = connection.await; });
    let row = client.query_one("SELECT current_database(), current_user", &[]).await?;
    println!("{} as {}", row.get::<_, String>(0), row.get::<_, String>(1));
    Ok(())
}`,
    },
    {
      id: 'ruby',
      label: 'Ruby',
      install: 'gem install pg',
      code: `require 'pg'

conn = PG.connect('${uri}')
res = conn.exec('SELECT current_database(), current_user')
puts res.first
conn.close`,
    },
    {
      id: 'java',
      label: 'Java',
      code: `import java.sql.*;

var url = "jdbc:postgresql://${conn.host}:${conn.port}/${conn.database}?sslmode=${conn.sslMode}";
try (var conn = DriverManager.getConnection(url, "${conn.role}", "${pwd}")) {
    var rs = conn.createStatement().executeQuery("SELECT current_database(), current_user");
    if (rs.next()) {
        System.out.println(rs.getString(1) + " as " + rs.getString(2));
    }
}`,
    },
    {
      id: 'elixir',
      label: 'Elixir',
      install: '{:postgrex, "~> 0.19"}',
      code: `{:ok, pid} = Postgrex.start_link(
  hostname: "${conn.host}",
  port: ${conn.port},
  database: "${conn.database}",
  username: "${conn.role}",
  password: "${pwd}",
  ssl: ${conn.sslMode === 'require' ? 'true' : 'false'}
)

{:ok, res} = Postgrex.query(pid, "SELECT current_database(), current_user", [])
IO.inspect(res.rows)`,
    },
    {
      id: 'psql',
      label: 'psql',
      code: `psql "${uri}"`,
    },
  ]
}
