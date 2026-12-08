-- =====================================================================
-- 07 — Pesquisa de satisfação pelo WhatsApp com botões (no lugar do link).
-- Idempotente. Tudo é configurado na aba Configurações > Pesquisa no WhatsApp.
--
-- Fluxo: conversa resolvida -> "Como foi esse atendimento?" [Bom] [Regular] [Ruim]
--        Bom -> agradece e acaba. Regular/Ruim -> lista de motivos -> comentário opcional.
-- Pode rodar numa conta de teste do Chatwoot (csat_wa_conta_id) antes da conta 3.
-- Na conta da auditoria a nota também entra em espelho.csat (id negativo), e daí
-- em todos os indicadores, fila de notas baixas e alertas que já existem.
-- =====================================================================

INSERT INTO auditoria.config (chave, valor) VALUES
  ('csat_wa_ativo',            '0'),
  ('csat_wa_conta_id',         ''),          -- vazio = conta da auditoria (config.php)
  ('csat_wa_api_token',        ''),          -- vazio = token do config.php (precisa ser de admin da conta escolhida)
  ('csat_wa_webhook_secret',   ''),          -- secret do webhook da conta de teste (opcional)
  ('csat_wa_caixas',           ''),          -- IDs das caixas que disparam a pesquisa (obrigatório)
  ('csat_wa_etiqueta',         'teste_csat'),-- só conversas com esta etiqueta; vazio = todas as conversas das caixas
  ('csat_wa_envio',            'chatwoot'),  -- chatwoot (mensagem interativa pela API do Chatwoot) | uazapi
  ('csat_wa_uazapi_url',       ''),
  ('csat_wa_uazapi_token',     ''),
  ('csat_wa_texto',            'Olá, {nome}! Seu atendimento com {agente} foi concluído. Como foi esse atendimento?'),
  ('csat_wa_pular_inatividade','1'),         -- não envia quando o atendente encerrou por falta de interação
  ('csat_wa_lembrete_horas',   '3'),         -- 0 = sem lembrete
  ('csat_wa_comentario_min',   '30')         -- quanto tempo espera o comentário depois do motivo
ON CONFLICT (chave) DO NOTHING;

CREATE TABLE IF NOT EXISTS auditoria.csat_whatsapp (
  id serial PRIMARY KEY,
  conta_id int NOT NULL,
  conversation_id int NOT NULL,               -- display_id
  inbox_id bigint, contato_id bigint, contato_nome text, telefone text,
  agente_id bigint, agente_nome text,
  etapa text NOT NULL DEFAULT 'nota'
        CHECK (etapa IN ('nota', 'motivo', 'comentario', 'concluida', 'sem_resposta', 'interrompida', 'erro')),
  nota text,                                  -- bom | regular | ruim
  rating int,                                 -- 5 | 3 | 1 (escala do Chatwoot)
  motivo text,
  motivo_sistema boolean NOT NULL DEFAULT false,  -- problema do sistema: não conta na nota do agente
  comentario text,
  enviado_em timestamptz DEFAULT now(),
  lembrete_em timestamptz,
  nota_em timestamptz, motivo_em timestamptz, comentario_em timestamptz, concluida_em timestamptz,
  ultima_interacao_em timestamptz,
  reresolver_ate timestamptz,                 -- até quando o "reabriu/resolveu" da conversa é da pesquisa
  resolver_pendente boolean NOT NULL DEFAULT false,
  erro text,
  UNIQUE (conta_id, conversation_id)
);
CREATE INDEX IF NOT EXISTS ix_csatwa_etapa ON auditoria.csat_whatsapp (etapa, enviado_em);

-- Resumo para a aba Configurações e para comparar com o link antigo
CREATE OR REPLACE VIEW auditoria.vw_csat_whatsapp_resumo AS
SELECT conta_id,
       count(*)                                                    AS enviadas,
       count(*) FILTER (WHERE rating IS NOT NULL)                  AS respondidas,
       round(100.0 * count(*) FILTER (WHERE rating IS NOT NULL) / NULLIF(count(*), 0), 1) AS taxa_resposta_pct,
       count(*) FILTER (WHERE nota = 'bom')                        AS bom,
       count(*) FILTER (WHERE nota = 'regular')                    AS regular,
       count(*) FILTER (WHERE nota = 'ruim')                       AS ruim,
       count(*) FILTER (WHERE comentario IS NOT NULL)              AS com_comentario,
       count(*) FILTER (WHERE etapa = 'interrompida')              AS interrompidas,
       count(*) FILTER (WHERE etapa = 'erro')                      AS erros
FROM auditoria.csat_whatsapp
GROUP BY conta_id;
