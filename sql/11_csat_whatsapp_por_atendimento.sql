-- =====================================================================
-- 11 — Pesquisa no WhatsApp: uma pesquisa por ATENDIMENTO, não por conversa.
-- No WhatsApp a mesma conversa do contato é reaproveitada a cada atendimento,
-- então ela pode receber nova pesquisa quando for resolvida de novo.
-- Só não pode haver duas pesquisas em andamento na mesma conversa. Idempotente.
-- =====================================================================
ALTER TABLE auditoria.csat_whatsapp DROP CONSTRAINT IF EXISTS csat_whatsapp_conta_id_conversation_id_key;
CREATE UNIQUE INDEX IF NOT EXISTS ux_csatwa_em_andamento ON auditoria.csat_whatsapp (conta_id, conversation_id)
  WHERE etapa IN ('nota', 'motivo', 'comentario');
CREATE INDEX IF NOT EXISTS ix_csatwa_conversa ON auditoria.csat_whatsapp (conta_id, conversation_id, id DESC);

INSERT INTO auditoria.config (chave, valor) VALUES
  ('csat_wa_intervalo_horas', '2')   -- não manda outra pesquisa ao mesmo cliente antes disso (0 = sem limite)
ON CONFLICT (chave) DO NOTHING;
