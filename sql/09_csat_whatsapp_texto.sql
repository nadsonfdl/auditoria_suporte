-- =====================================================================
-- 09 — Pesquisa no WhatsApp: cliente que escreve em vez de clicar.
-- "Foi excelente o atendimento" vira nota (IA ou palavras-chave). Idempotente.
-- =====================================================================
INSERT INTO auditoria.config (chave, valor) VALUES
  ('csat_wa_texto_livre', 'ia')            -- ia | palavras | desligado
ON CONFLICT (chave) DO NOTHING;

-- de onde veio a nota: botao | texto_ia | texto_palavras
ALTER TABLE auditoria.csat_whatsapp ADD COLUMN IF NOT EXISTS nota_origem text;
UPDATE auditoria.csat_whatsapp SET nota_origem = 'botao' WHERE nota_origem IS NULL AND rating IS NOT NULL;
