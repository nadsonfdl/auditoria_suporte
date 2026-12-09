-- =====================================================================
-- 16 — Pesquisa no WhatsApp: quando a cópia de cada envio chegou ao iTalk.
-- A conversa só é resolvida depois que a cópia do último envio chegou; resolver antes faz a
-- integração da uazapi abrir uma conversa nova só para a cópia (visto na 80432). Idempotente.
-- =====================================================================
ALTER TABLE auditoria.csat_wa_envios ADD COLUMN IF NOT EXISTS copiado_em timestamptz;
-- id (no iTalk) da cópia/mensagem da pesquisa: resposta que cita outra mensagem não é resposta da pesquisa.
ALTER TABLE auditoria.csat_wa_envios ADD COLUMN IF NOT EXISTS msg_id bigint;
CREATE INDEX IF NOT EXISTS ix_csatwa_envios_msg ON auditoria.csat_wa_envios (conta_id, conversation_id, msg_id);
