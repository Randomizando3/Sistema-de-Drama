# DramaFlix PWA

Webapp PWA em PHP puro para catalogo de dramas curtos no estilo DramaBox, com login, player, VIP, recompensas, notificacoes e painel admin. A primeira versao usa JSON em `storage/database.json`, preparada para migrar para PostgreSQL depois.

## Rodar localmente

Copie o exemplo de variaveis e ajuste os valores locais:

```powershell
copy .env.example .env
```

```powershell
php -S localhost:8080 -t .
```

Acesse `http://localhost:8080`.

## Credenciais demo

- Admin: `admin@dramas.test` / `Admin@123`
- Usuario: `usuario@dramas.test` / `Usuario@123`

Esses dados sao gerados pelo seed inicial quando `storage/database.json` ainda nao existe. Troque todos os valores antes de publicar em producao.

## Modulos entregues

- Catalogo responsivo com busca, categorias, destaques e favoritos.
- Catalogo demo populado com dramas, episodios e usuarios de teste.
- Pagina de drama com episodios gratis/VIP.
- Player HTML5 com progresso, legenda VTT, Picture-in-Picture e tentativa de transmissao quando o navegador suporta.
- Login, cadastro, perfil e notificacoes internas.
- Recompensas com check-in diario, coins e troca por dias VIP.
- Planos Premium com checkout Mercado Pago configuravel no admin.
- Painel admin visual com KPIs, receita, fila editorial, categorias, dramas, episodios, usuarios, assinaturas, gateway e notificacoes.
- PWA com `manifest.webmanifest`, service worker e tela offline.

## Publicacao em VPS

1. Envie os arquivos para o diretorio do site.
2. Garanta PHP 8.2+.
3. De permissao de escrita para `storage/`.
4. Ajuste `APP_URL`, credenciais e tokens na `.env` ou no painel admin.
5. Aponte o dominio para `index.php`.

Arquivos com dados sensiveis nao sao versionados: `.env`, `HestiaAndSSH.md` e `storage/database.json`.

## Mercado Pago

Para checkout real, preencha pelo admin em `Assinaturas > Mercado Pago` ou pela `.env`:

```env
MERCADO_PAGO_PUBLIC_KEY=...
MERCADO_PAGO_ACCESS_TOKEN=...
MERCADO_PAGO_WEBHOOK_SECRET=...
```

O admin mostra a URL de webhook para cadastrar no painel do Mercado Pago. Retorno e webhook consultam a API do Mercado Pago, registram o pagamento e liberam premium quando o status vier aprovado.
