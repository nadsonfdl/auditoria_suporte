-- =====================================================================
-- 14 — Pesquisa no WhatsApp: nada fica preso.
--  - ultima_msg_id: a mesma mensagem nunca é tratada duas vezes (webhook repetido ou conferência do agendador)
--  - repasse para a Guta: pedido de verdade no meio da pesquisa vai para o atendimento normal
-- Idempotente.
-- =====================================================================
ALTER TABLE auditoria.csat_whatsapp ADD COLUMN IF NOT EXISTS ultima_msg_id bigint;

INSERT INTO auditoria.config (chave, valor) VALUES
  ('csat_wa_repassar_url',    ''),   -- URL do webhook "IA Guta" (vazio = não repassa; a conversa só fica aberta para a equipe)
  ('csat_wa_repassar_secret', '')
ON CONFLICT (chave) DO NOTHING;
