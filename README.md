# Auditoria Suporte — iTalk (conta 3)

Indicadores e auditoria de CSAT do suporte, alimentados pela **API e webhook do iTalk** (Chatwoot 4.16, self-hosted).
O banco do iTalk **não é alterado**: tudo fica num banco de análise separado (`auditoria_suporte`), consumido pelo Metabase.

## Estrutura

```
auditoria_suporte/
├── .htaccess              # bloqueia o projeto inteiro na web
├── public/
│   ├── .htaccess          # libera SOMENTE webhook.php e painel.php
│   ├── webhook.php        # recebe eventos de status das conversas (tempo real)
│   └── painel.php         # painel de BI (login, visão geral, atendentes, fila de auditoria)
├── bin/
│   ├── sync_api.php       # sincronização via API (cron a cada 15 min)
│   ├── analisar_ia.php    # análise de IA das notas baixas (cron)
│   ├── agendador.php      # alertas, resumo semanal, temas e auditoria de qualidade (cron 5 min)
│   ├── criar_usuario.php  # gera usuário/senha do painel
│   └── atualizar.sh       # atualiza o servidor pela main
├── src/
│   ├── lib.php            # funções compartilhadas (API, banco, mapeamento)
│   ├── ia.php             # transcrição, máscara de dados pessoais, chamada à IA
│   ├── painel.php         # consultas do painel de BI
│   ├── sync.php           # sincronização via API (funções)
│   ├── notificar.php      # configurações, e-mail (SMTP) e WhatsApp
│   ├── automacoes.php     # alerta, resumo semanal, pós-vendas, temas, issue no GitHub
│   ├── qa.php             # auditoria de qualidade por IA de todas as conversas
│   ├── csat_whatsapp.php  # pesquisa de satisfação pelo WhatsApp com botões
│   ├── okr.php            # cálculo dos 5 indicadores do OKR 2027
│   ├── views/             # telas do painel (login, diagnóstico, atendentes, fila)
│   └── vendor/            # Chart.js 4.4.1 (MIT), embutido na página — sem CDN
├── sql/
│   ├── 01_schema.sql      # tabelas, fila CSAT e views do Metabase
│   ├── 02_ia.sql          # colunas da análise de IA + view de motivos
│   ├── 03_painel.sql      # views do painel de BI
│   ├── 04_automacoes.sql  # configurações, envios, temas, pós-vendas
│   ├── 05_qualidade.sql   # auditoria de qualidade por IA
│   ├── 07_csat_whatsapp.sql # pesquisa de satisfação pelo WhatsApp
│   ├── 18_okr_2027.sql    # indicadores do OKR 2027 (CSAT, AuditorIA, Qualidade, Tempo, RPC)
│   └── 99_permissoes.sql  # grants do Metabase (roda por último)
├── config/
│   ├── config.example.php # modelo
│   └── config.php         # (não versionado) token, senha, etc.
└── docs/plano_b_banco/    # alternativa lendo direto do banco do Chatwoot (não usada)
```

## Arquitetura

```
iTalk (Chatwoot)  ── banco NÃO é alterado
   │  API (token de admin da conta 3)          → bin/sync_api.php (cron)
   │  Webhook da conta 3 (status de conversa)  → public/webhook.php
   ▼
Banco auditoria_suporte
   ├─ espelho.*    → conversas, CSAT, agentes, times, caixas, contatos (só conta 3)
   └─ auditoria.*  → eventos do webhook, fila CSAT, observações, config, views
   ▼
Metabase → indicador de resolução + fila CSAT editável + e-mail semanal ao pós-vendas
```

Detalhes do iTalk (validados em 25/11/2026):
- Na API, `id` da conversa = número exibido na tela (display_id). O CSAT usa o mesmo número em `conversation_id`.
- Datas das conversas e do CSAT vêm em unix (segundos).
- Rack::Attack ativo: 3000 req/min por IP (o sync faz pausa entre páginas). Cloudflare na frente.
- Já existe o webhook "IA Guta" na conta 3; o da auditoria é um segundo webhook, independente.

## Requisitos

- **PHP 5.6+** com `pdo_pgsql` e `curl` (o código é compatível com 5.6, verificado com PHPCompatibility).
- **PostgreSQL 9.5+** para o banco de análise.
  Se o PHP 5.6 não conseguir autenticar no Postgres (erro de SCRAM), o `libpq` dele é antigo: crie a senha do usuário com `md5`
  (`SET password_encryption = 'md5'; ALTER ROLE auditoria_app PASSWORD '...';`) e use `md5` no `pg_hba.conf` para esse usuário.
- Apache com `AllowOverride All` (ou `AuthConfig`) na pasta do projeto.

## Instalação

1. **Código**: clonar dentro da pasta web (`.../code/auditoria_suporte`).
   O Apache precisa de `AllowOverride All` (ou `AuthConfig`) nessa pasta para os `.htaccess` valerem.
2. **Banco**:
   ```bash
   sudo -u postgres psql -c "CREATE ROLE auditoria_app LOGIN PASSWORD 'TROQUE';"
   sudo -u postgres psql -c "CREATE DATABASE auditoria_suporte OWNER auditoria_app;"
   psql -h 127.0.0.1 -U auditoria_app -d auditoria_suporte -f sql/01_schema.sql
   ```
   Ajustar `auditoria.config`: `italk_url`, `csat_nota_corte`, `csat_inicio`, `rastreio_inicio` (= dia em que o webhook for ligado).
3. **Config**: `cp config/config.example.php config/config.php` → preencher; `webhook_token` com `openssl rand -hex 24`; `chmod 640`.
4. **Primeira carga**: `php bin/sync_api.php` (busca desde `carga_inicio`).
5. **Cron**:
   ```
   */15 * * * * php /CAMINHO/auditoria_suporte/bin/sync_api.php >> /var/log/auditoria_sync.log 2>&1
   5,20,35,50 * * * * php /CAMINHO/auditoria_suporte/bin/analisar_ia.php >> /var/log/auditoria_ia.log 2>&1
   */5 * * * * php /CAMINHO/auditoria_suporte/bin/agendador.php >> /var/log/auditoria_agendador.log 2>&1
   ```
6. **Conferir segurança** (obrigatório antes de cadastrar o webhook):
   ```bash
   curl -I https://appiasuporte.igut.med.br/auditoria_suporte/config/config.php   # 403
   curl -I https://appiasuporte.igut.med.br/auditoria_suporte/src/lib.php         # 403
   curl -X POST "https://appiasuporte.igut.med.br/auditoria_suporte/webhook.php?token=TOKEN" -d '{}'   # {"ok":true}
   curl -X POST "https://appiasuporte.igut.med.br/auditoria_suporte/webhook.php?token=errado" -d '{}'  # 403
   ```
7. **Webhook** (no servidor do iTalk, via API ou tela Configurações → Integrações → Webhooks da conta 3):
   ```bash
   curl -s -X POST -H "api_access_token: TOKEN" -H "Content-Type: application/json" \
     "https://ITALK/api/v1/accounts/3/webhooks" \
     -d '{"webhook":{"url":"https://appiasuporte.igut.med.br/auditoria_suporte/webhook.php?token=WEBHOOK_TOKEN","subscriptions":["conversation_created","conversation_status_changed","conversation_updated"]}}'
   ```
   Conferir: `SELECT * FROM auditoria.webhook_eventos ORDER BY id DESC LIMIT 5;`
   **Assinatura**: copie o `secret` do webhook (GET `/api/v1/accounts/3/webhooks`) para `webhook_secret` no `config.php`.
   Com ele preenchido, o endpoint só aceita eventos com `X-Chatwoot-Signature` válida (HMAC-SHA256 de `"<timestamp>.<corpo>"`), além do token.
8. **Metabase** (usuário `metabase_auditoria`, ver fim do `sql/01_schema.sql`):
   - **Auditor resolução** → `auditoria.vw_indicador_resolucao_semanal`
   - Detalhe por atendente/time/caixa → `auditoria.vw_conversas`
   - **Fila CSAT** → Model sobre `auditoria.csat_auditoria` + *Model actions* (Update: `status, classificacao, observacao, supervisor, avaliado_em`). Metabase ≥ 46.
   - **E-mail pós-vendas** → pergunta em `auditoria.vw_csat_fila` com `status = 'avaliado'` da semana anterior + *Subscription* semanal.

## Atualização (fluxo git)

Desenvolvimento acontece na branch `main` do GitHub. No servidor:
```bash
cd /var/www/webroot/ROOT/auditoria_suporte && bash bin/atualizar.sh
```
O script faz `fetch` + `merge --ff-only` da `main` (recusa se houver alteração local no servidor), valida a sintaxe
PHP com o PHP do servidor e reaplica `sql/*.sql` em ordem (todos idempotentes; `99_permissoes.sql` refaz os grants do Metabase).
Alterações de banco novas = novo arquivo `sql/NN_descricao.sql`. Nunca editar código direto no servidor.

## Painel de BI

`https://appiasuporte.igut.med.br/auditoria_suporte/painel.php` — login próprio (sessão + CSRF).

| Aba | O que mostra |
|---|---|
| **Diagnóstico** | **Indicadores do OKR 2027** no topo (5 cartões com meta e avisos + cobertura da avaliação); frase-resumo gerada dos dados; "do encerramento à satisfação" (encerradas → sem reabrir → **resolvidas de fato pela IA** → satisfeitos); KPIs com comparação e **semáforo de metas**; volume, resolução, mapa de calor, 1ª resposta, CSAT, notas, canais; **Guta** (contenção e resolução); motivos das notas baixas; **problemas recorrentes de produto** com issue no GitHub |
| **Calibração** | Conferência mensal da IA: a supervisora dá a nota da Qualidade às cegas; matriz cliente × AuditorIA e discordâncias |
| **Qualidade (IA)** | Auditoria de **todas** as conversas encerradas, com ou sem nota: resolução real, nota de qualidade por critério, falhas com trecho da conversa, risco de insatisfação sem nota, cliente sem resposta, maior espera, motivos de contato, Guta × equipe, conversas que pedem atenção |
| **Atendentes** | Destaques e ranking ordenável, incluindo qualidade e resolução real pela IA |
| **Auditoria CSAT** | Fluxo da diretoria: notas baixas + conversas de risco da IA → avaliação do supervisor → **e-mail ao pós-vendas com planilha** → retorno e "tratado" do pós-vendas |
| **Configurações** | Só administradores (`painel_admins`). Liga/desliga cada recurso, metas, destinatários, SMTP, WhatsApp, botões de teste e histórico de envios |

Todo indicador e gráfico tem um botão **i** com: o que é, como é calculado, como ler e referência de mercado.
Também: tour guiado (tecla T), modo apresentação (tecla A), impressão/PDF e animações sutis (respeitam "reduzir movimento").

Criar usuário:
```bash
php bin/criar_usuario.php marcelo 'SenhaForte123'   # cola a linha gerada em 'painel_usuarios' no config/config.php
```

## Automações (bin/agendador.php, cron a cada 5 min)

```
*/5 * * * * php /CAMINHO/auditoria_suporte/bin/agendador.php >> /var/log/auditoria_agendador.log 2>&1
```
Cada execução, conforme o que estiver ligado em Configurações:

| Recurso | Como funciona |
|---|---|
| **Alerta de nota baixa** | Busca CSAT novo e avisa por e-mail e/ou WhatsApp em até 5 min (só notas recebidas depois de ligado; nunca repete) |
| **Resumo semanal** | No dia/hora configurados, e-mail com a semana anterior × retrasada (+ resumo curto no WhatsApp, opcional) |
| **Problemas recorrentes** | 1×/dia a IA agrupa notas baixas com causa em produto em temas; botão abre issue no GitHub |
| **Auditoria de qualidade** | A IA audita um lote de conversas encerradas; risco alto sem nota entra na fila do supervisor |

Envio ao pós-vendas: botão na Auditoria CSAT. Com e-mails do pós-vendas + SMTP configurados, envia e-mail com a planilha
e marca como enviado; sem isso, só marca e a planilha é baixada manualmente.

**E-mail:** PHPMailer (vendorizado em `src/vendor/PHPMailer`), SMTP com TLS/SSL. **WhatsApp:** pelo próprio iTalk (caixa
de WhatsApp da conta), Evolution API, Z-API ou webhook genérico (n8n/Make). Segredos ficam no banco e nunca voltam à tela.
Tudo que é enviado fica em `auditoria.envios` (aba Configurações > Histórico).

## Pesquisa de satisfação no WhatsApp (botões no lugar do link)

Configurada em **Configurações > Pesquisa no WhatsApp**. Código em `src/csat_whatsapp.php`, banco em `sql/07_csat_whatsapp.sql`, `sql/08_csat_whatsapp_config.sql`, `sql/09_csat_whatsapp_texto.sql`, `sql/10_painel_pesquisa.sql`, `sql/11_csat_whatsapp_por_atendimento.sql`, `sql/12_csat_whatsapp_segunda_pergunta.sql`, `sql/13_csat_whatsapp_conversa_adiada.sql` `sql/14_csat_whatsapp_sem_preso.sql` e `sql/15_csat_whatsapp_envios.sql`.

Padrão (modelo da supervisora; tudo editável no painel, com prévia e validação dos limites do WhatsApp):
```
1ª pergunta (atendimento — conta na nota do atendente)
  "Olá, {nome}! Seu atendimento com {agente} foi concluído. Como foi esse atendimento?"
  [😊 Bom] [😐 Regular] [😞 Ruim]
  Bom            -> "Que bom! Obrigado pela avaliação 💙"
  Regular / Ruim -> Demorou para responder · Não explicou/resolveu · Fui mal atendido · Outro motivo (escreve)
2ª pergunta (sistema / solução — nunca entra na nota do atendente), para todos
  "E como você avalia o sistema/solução do problema?"  lista 5 - Excelente … 1 - Péssimo
  1 a 3 -> Sistema lento/com erro · Correção demorando · Problema de outra área · Outro motivo (escreve)
  4 e 5 -> pede comentário
-> "Obrigado pelo retorno! Sua avaliação vai nos ajudar a melhorar 💙"
```
A 2ª pergunta pode ser desligada. Cada pergunta tem opções, "pedir motivo até", motivos, quando pedir comentário
(nunca | notas baixas | notas boas | todas) e textos próprios.
- **Opções de nota**: uma por linha, `Texto|nota 1–5`. Até 3 = botões (20 caracteres); 4 a 10 = lista (24).
- **Motivos**: um por linha; `|sistema` não conta na nota do atendente, `|outro` pede para o cliente escrever. Vazio = sem motivo.
- **Comentário**: só nas notas baixas, em todas, ou nunca.
- **Textos**: agradecimentos, pergunta do motivo, botões das listas, pedidos de comentário, lembrete.
- **Prazos**: lembrete, validade (até 24 h) e espera do comentário.
- **Uma pesquisa por atendimento**: em caixas com "reabrir a mesma conversa", a conversa recebe nova pesquisa a cada atendimento
  resolvido, desde que não haja pesquisa em andamento nem uma enviada há menos do intervalo mínimo (padrão 2 h).
- Configuração com problema (ex.: título longo) aparece em vermelho no painel e a pesquisa **não dispara** até corrigir.

### Cliente que escreve em vez de clicar
Configurável em "Se o cliente escrever em vez de clicar" (`csat_wa_texto_livre`):
- **IA** (padrão, usa a chave de IA do `config.php`): "Foi excelente o atendimento" vira nota; "Demorou demais" vira nota baixa
  com o motivo; "Foi ótimo, mas preciso de outra coisa" vira nota e a conversa fica aberta; "Quero falar sobre X" não é avaliação
  (a pesquisa para e fica com a equipe). O texto vira o comentário. Uma tentativa de até 10 s; se a IA falhar, usa palavras-chave.
- **Palavras-chave**: excelente, ótimo, muito bom, 👍… / regular, mais ou menos / ruim, péssimo, não resolveu, "não foi bom"…
  Ignora saudações ("bom dia") e textos longos ou com pergunta.
- **Desligado**: qualquer texto no lugar da nota encerra a pesquisa e fica com a equipe.
A tabela do painel mostra "escrita (IA)" ou "escrita (palavras)" nas notas que vieram de texto. Na etapa do comentário,
se o cliente escolher outro motivo da lista, ele é somado ao primeiro ("Não resolveu; Erro/lentidão no sistema").

### Conversa adiada enquanto a pesquisa está aberta (padrão)
Na caixa do suporte (conta 3) cada mensagem depois de "resolvida" abre uma **conversa nova** (integração uazapi). Para a resposta
cair na conversa avaliada, a auditoria deixa a conversa **adiada** (*snoozed*) enquanto a pesquisa estiver aberta:
- atendente resolve → pesquisa sai → conversa adiada (some da caixa de entrada, conta como resolvida nos indicadores);
- cliente responde → a integração reabre **a mesma conversa** → a auditoria processa e adia de novo;
- pesquisa termina ou vence (validade) → a conversa é resolvida de vez;
- pedido novo no meio (ou logo depois) → a conversa fica aberta com a equipe e a reabertura conta normalmente.
"Pendente" não serve: a regra 121 "REABRIR PENDENTES" do iTalk reabre na hora (testado em 09/12).
Configurável em "Enquanto a pesquisa está aberta, a conversa fica": adiada | resolvida.
Durante a validade, um assunto novo do mesmo cliente entra nessa conversa (reaberta) em vez de abrir outra: use validade curta.

**Telefones de teste** (Configurações → Pesquisa no WhatsApp): a pesquisa funciona para esses números, mas as conversas, eventos e notas deles não entram em nenhum relatório (nem pelo webhook, nem pelo sync). Para apagar o que entrou antes do cadastro: `php bin/limpar_testes.php` (mostra) e `php bin/limpar_testes.php --apagar` (apaga; pesquisa em andamento fica). Só mexe no banco da auditoria, nunca no iTalk.

**Nada fica preso** (cada caso testado):
| Situação | O que acontece |
|---|---|
| Cliente escreve um assunto (não é nota) | Pesquisa para, conversa **aberta**, mensagem repassada para a Guta sem a etiqueta |
| Nota + pedido ("foi ótimo, mas preciso de…") | Nota gravada, conversa aberta, repasse para a Guta |
| Comentário com cara de pedido ("?", "preciso", "não consigo"…) | Basta a IA **ou** as palavras-chave acharem pedido: vai para o atendimento |
| Texto que não é nota na 2ª pergunta | Vira comentário só sem sinal de pedido; senão, atendimento |
| Áudio, foto ou figurinha no meio | Atendimento (a nota já dada fica) |
| "Não", "não, obrigado", "nada"… no comentário | Não vira comentário; a pesquisa segue/encerra |
| Atendente escreve na conversa com pesquisa aberta | Pesquisa sai do caminho, conversa volta para **aberta** |
| Cópia da própria pesquisa no iTalk (a uazapi copia o que foi enviado como saída da "Secretária Virtual") | Reconhecida pelo texto guardado antes do envio (`csat_wa_envios`) e ignorada |
| Conversa resolvida e a cópia da pergunta abrindo conversa nova | A conversa é etiquetada e **adiada antes** do envio; e só é resolvida no fim depois que a cópia da última mensagem chegou |
| Cliente responde **citando** outra mensagem (ex.: a pergunta do atendente) | Não é resposta da pesquisa: a pesquisa para e a conversa abre para a equipe/Guta (exceto se o texto for um botão) |
| Cliente escreve resposta a uma pergunta do atendente, sem citar | A IA recebe a última mensagem do atendente como contexto e não trata como avaliação |
| Webhook falhou / mensagem não tratada | Agendador (5 min) acha a conversa aberta, trata a mensagem e adia de novo |
| Atendente reabriu sem o cliente escrever | Agendador tira a pesquisa do caminho; conversa fica aberta com a equipe |
| Mesma mensagem chega duas vezes | Tratada uma vez só (`ultima_msg_id`) |
| Ninguém responde | Na validade a conversa é resolvida; adiamento tem folga de 12 h |

Repasse para a Guta: "Repassar pedidos para a Guta" (`csat_wa_repassar_url`, URL do webhook "IA Guta"; secret opcional para a assinatura).

**Guta**: enquanto a pesquisa está aberta a conversa tem a etiqueta `pesquisa_csat`. No `ia_suporte`, no início do
tratamento de `message_created` da triagem, ignore conversas com essa etiqueta:
```php
$labels = webhook_primeiro_valor($payload, array('conversation.labels', 'labels'));
if (is_array($labels) && in_array('pesquisa_csat', $labels, true)) {
    return;   // resposta da pesquisa de satisfação: quem trata é a auditoria
}
```

### Conversa: não reabrir pela pesquisa, mas não prender pedido novo
- Resposta da pesquisa (botão, item da lista, comentário) → a conversa é **resolvida de novo** e os eventos viram `csat_wa_status`
  (não contam como reabertura).
- Mensagem que **não** é resposta (texto no lugar da nota, mensagem depois da pesquisa terminar) → a pesquisa para e a conversa
  **fica aberta** com a equipe.
- Texto livre no lugar do motivo → vira comentário e a conversa fica aberta.
- Comentário → configurável: *auto* (padrão: resolve, mas fica aberta se tiver "?" ou palavras como "preciso", "não consigo"),
  *sempre resolve* ou *sempre fica aberta*.
- **Etiqueta `pesquisa_csat`** enquanto a pesquisa está aberta: use nas regras da Guta, bots e automações do iTalk para ignorar
  essas mensagens. Sai sozinha quando a pesquisa termina.
- A resposta é reconhecida pelo texto do botão, pelo id (`csat_ruim`, `csat_m_nao_resolveu`) ou pelo formato que a uazapi
  repassa ao Chatwoot (`✅ 😞 Ruim (id csat_ruim)`, com a pergunta citada antes).

Na conta da auditoria a nota entra em `espelho.csat` com id negativo (indicadores, fila de notas baixas e alertas).
Motivo "sistema" fica sem atendente. Cada conversa ganha uma nota interna com o resultado.
Não envia quando o atendente encerrou por falta de interação (configurável). Envio pelo Chatwoot (`input_select`) ou pela uazapi (`/send/menu`).

### Onde ver os resultados: tela "Pesquisa" do painel
Tudo o que a pesquisa coleta aparece no painel, com os mesmos filtros das outras telas (período, atendente, time, caixa).
Só a conta da auditoria aparece; a conta de teste nunca entra.
- **Indicadores**: enviadas, taxa de resposta, % satisfeitos (meta 85%), nota média, notas baixas (e quantas por problema do
  sistema), comentários e notas escritas — com comparação ao período anterior.
- **Como os clientes avaliaram** (cada opção) e **O que o cliente apontou** (motivos, com os de sistema em destaque).
- **Respostas por dia/semana** e **O que aconteceu com as pesquisas** (respondidas, depois do lembrete, sem resposta,
  mudaram de assunto, em andamento, erro).
- **Sistema e solução** (2ª pergunta): média, % satisfeitos, distribuição e motivos ("o que travou no sistema").
- **Por atendente**: enviadas, respondidas, taxa, satisfeitos, média, notas baixas sem contar sistema, motivo mais citado e, só como contexto, a média do sistema.
- **O que os clientes disseram**: cada resposta com motivo/comentário e link para o iTalk; filtros "só notas baixas" e
  "só com comentário"; planilha com todas as respostas (`?p=pesquisa&csv=1`).
- No **Diagnóstico**, o bloco "O que os clientes responderam" resume a pesquisa e leva para a tela.
- As notas continuam entrando no CSAT, no ranking de **Atendentes** e na **Auditoria CSAT** (fila de notas baixas), como antes.

### Testar numa outra conta antes da conta 3
1. No iTalk, na conta de teste: crie a etiqueta `teste_csat`, deixe o CSAT nativo da caixa **desligado** e cadastre um webhook
   com a mesma URL do `webhook.php`, eventos `conversation_status_changed` e `message_created`.
2. No painel: **Configurações > Atualização do banco**, depois **Pesquisa no WhatsApp**: conta de teste, token de um admin dessa conta,
   ID da caixa, etiqueta `teste_csat`, ligar e salvar.
3. Com o seu número: abra uma conversa, coloque a etiqueta e resolva. Ou use **Enviar pesquisa agora** com o nº da conversa.
4. Percorra os caminhos (Bom; Ruim + motivo + comentário; escrever texto no lugar da nota) e confira a tabela na mesma tela.
   As notas da conta de teste **não** entram nos indicadores.
5. Para valer na conta 3: apague o campo "Conta" (ou ponha 3), apague o token (usa o do `config.php`), troque as caixas,
   **adicione `message_created` ao webhook da conta 3** e, quando quiser atingir todos os clientes, apague a etiqueta.

## Indicadores do OKR 2027 (tela inicial)

Os 5 indicadores da diretoria (regras de 18/12/2026) ficam no topo do **Diagnóstico**, com meta, situação e avisos.
Banco: `sql/18_okr_2027.sql` (`auditoria.vw_okr`, 1 linha por conversa). Cálculo: `src/okr.php`. Configuração: **Configurações > Indicadores 2027**.

| # | Indicador | Cálculo | Meta |
|---|---|---|---|
| 1 | CSAT | (Satisfeito + Muito Satisfeito) ÷ contatos avaliados, cliente + AuditorIA. Encantamento = Muito Satisfeito ÷ avaliados | 92% (encantamento 40%) |
| 2 | AuditorIA | positivos da IA ÷ contatos que o cliente não avaliou (depois de 24 h) | 92% |
| 3 | Qualidade (IA) | média da nota do contato: técnica × 0,40 + cordialidade × 0,30 + clareza × 0,30 (0–100, âncoras e regra de gravidade no prompt) | ≥ 85 |
| 4 | Tempo médio de resolução | média de (1º encerramento − abertura), em horas úteis ou corridas; mediana ao lado | ≤ 3 h |
| 5 | RPC | 1ºs contatos sem retorno do mesmo problema em 7 dias e sem "não resolvido/sem resposta" ÷ 1ºs contatos | 80% |

- **Escala nova da pesquisa**: 😊 Muito Satisfeito (5) · 🙂 Satisfeito (4) · 😞 Insatisfeito (1). O `18_okr_2027.sql` troca a configuração só se ela ainda era o padrão antigo (Bom/Regular/Ruim) e grava o dia em `okr_escala_inicio` (quebra de série). A nota do link antigo (1–5) entra na mesma régua: 5 = Muito Satisfeito, 4 = Satisfeito, 1–3 = Insatisfeito.
- **Universo**: conversas resolvidas das caixas auditadas, sem telefones de teste, sem **dias excluídos** (Configurações > Dias fora dos indicadores), sem as só com a Guta (ajustável) e sem a conversa anterior quando o cliente voltou com o mesmo problema (conta a que resolveu). Conversas sem pedido a avaliar (só "bom dia", não é atendimento) ficam fora do CSAT, da Qualidade, do tempo e do RPC.
- **IA**: a auditoria de qualidade (agendador) passou a gravar, por conversa, `aud_csat` (AuditorIA), `q_tecnica/q_cordialidade/q_clareza/q_nota` e `retorno_de` (a IA recebe as conversas do mesmo cliente nos 7 dias anteriores e diz se é o mesmo problema). A pesquisa do WhatsApp é **retirada da transcrição** antes de ir para a IA, para a AuditorIA não ver a nota do cliente. As conversas da janela (`qa_dias`) são relidas aos poucos no formato novo (`qa_versao = 2`), das mais antigas para as mais novas.
- **Encerramento**: primeiro evento `resolved` do webhook (o adiamento da pesquisa não conta); sem webhook, a última atividade.
- **Calibração** (tela Calibração, link no cartão de Qualidade): a supervisora dá a nota de uma amostra estável de ≥ 10% dos contatos, sem ver a da IA; concorda com diferença ≤ 10 pontos em ≥ 90%. A AuditorIA é comparada com a nota do cliente nos contatos com as duas vias (positivo × negativo ou categoria exata). Sem calibração, o indicador aparece "sob calibração" e não conta para meta nem bônus.
- **Avisos**: menos de 30 casos = "amostra pequena"; RPC "provisório" até 7 dias depois do fim do período. Todos os números com 2 casas.

## Análise de IA das notas baixas

Para cada item da fila de CSAT baixo, `bin/analisar_ia.php`:
1. busca a conversa completa pela API (`/conversations/{id}/messages`, paginando);
2. monta a transcrição (cliente / Guta / atendente / notas internas / eventos do sistema) e **mascara e-mail, telefone, CPF e CNPJ**;
3. envia ao modelo de IA configurado (Anthropic ou OpenAI) junto com a nota e o comentário do cliente;
4. grava em `auditoria.csat_auditoria`: `ia_motivo`, `ia_categoria`, `ia_responsavel`, `ia_gravidade`, `ia_resumo`, `ia_evidencias`, `ia_sugestao`, `ia_confianca`.

O supervisor vê a análise pronta na fila (`vw_csat_fila`) e só confirma/ajusta a `classificacao` e a `observacao`.
`auditoria.vw_csat_motivos_ia` agrega por categoria/responsável/atendente para o gráfico "Por que as notas são baixas".

Instalação:
```bash
psql -h 127.0.0.1 -U auditoria_app -d auditoria_suporte -f sql/02_ia.sql
# config/config.php: ia_provider, ia_api_key, ia_model
php bin/analisar_ia.php
# cron, logo depois do sync:
5,20,35,50 * * * * php /CAMINHO/auditoria_suporte/bin/analisar_ia.php >> /var/log/auditoria_ia.log 2>&1
```
Até 3 tentativas por item (erro fica em `ia_erro`). Reanalisar: `UPDATE auditoria.csat_auditoria SET ia_analisado_em = NULL, ia_tentativas = 0 WHERE id = X;`
O servidor precisa de saída HTTPS para `api.anthropic.com` ou `api.openai.com`.

## Indicador

| Coluna | Cálculo | Vale para |
|---|---|---|
| `pct_resolvidas` | resolvidas / total | todo o histórico |
| `pct_resolucao_conversa` | resolvidas **sem reabrir** / total | conversas criadas após ligar o webhook |

Reabertura = evento `open` logo após um `resolved` (vindo do webhook). A API não guarda histórico de status.

## Pendências com o Marcelo
- Definição de "resolvido na conversa" (sem reabrir? sem escalar? resolvido pela Guta?)
- Nota de corte do CSAT (≤2 ou ≤3)
- Supervisor por time ou geral; prazo semanal
- Pós-vendas só recebe ou também registra o tratamento

## Próximas fases
- Tela PHP própria para o supervisor (no lugar do Actions do Metabase)
- Marcar `enviado_em` automaticamente; retorno do pós-vendas
- Indicador de resolução da Guta (IA)
- Validar assinatura do webhook (secret do Chatwoot) além do token na URL
