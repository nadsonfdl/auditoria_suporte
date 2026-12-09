-- =====================================================================
-- 15 — Pesquisa no WhatsApp: textos que a própria pesquisa enviou.
-- A integração da uazapi copia para o iTalk (como mensagem de saída da "Secretária Virtual") o que a
-- pesquisa manda pelo WhatsApp. Guardando o texto antes de enviar, a auditoria reconhece a cópia e não
-- confunde com um atendente retomando a conversa. Limpeza automática após 3 dias. Idempotente.
-- =====================================================================
CREATE TABLE IF NOT EXISTS auditoria.csat_wa_envios (
  id bigserial PRIMARY KEY,
  csat_id int NOT NULL,
  conta_id int NOT NULL,
  conversation_id int NOT NULL,
  texto_norm text NOT NULL,
  enviado_em timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS ix_csatwa_envios_conv ON auditoria.csat_wa_envios (conta_id, conversation_id, enviado_em);
