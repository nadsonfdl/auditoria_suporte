-- =====================================================================
-- 13 — Pesquisa no WhatsApp: conversa ADIADA (snoozed) enquanto a pesquisa está aberta.
-- Na caixa do suporte (conta 3) cada mensagem depois de "resolvida" abre uma conversa nova
-- (integração uazapi). Com a conversa adiada, a resposta do cliente cai na própria conversa
-- avaliada (testado em 09/12 na conversa 80260). Idempotente.
-- =====================================================================
INSERT INTO auditoria.config (chave, valor) VALUES
  ('csat_wa_conversa_durante', 'adiada')     -- adiada | resolvida
ON CONFLICT (chave) DO NOTHING;
