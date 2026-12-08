-- =====================================================================
-- 12 — Pesquisa no WhatsApp: 2ª pergunta (sistema / solução do problema), modelo da Beatriz.
--   1ª: "Como foi esse atendimento?"  Bom / Regular / Ruim  -> motivos (Regular/Ruim)
--   2ª: "E como você avalia o sistema/solução do problema?"  1 a 5  -> motivos (1–3) ou comentário (4–5)
-- A 2ª nunca entra na nota do atendente. Idempotente.
-- =====================================================================
ALTER TABLE auditoria.csat_whatsapp
  ADD COLUMN IF NOT EXISTS nota2 text,
  ADD COLUMN IF NOT EXISTS nota2_titulo text,
  ADD COLUMN IF NOT EXISTS rating2 int,
  ADD COLUMN IF NOT EXISTS nota2_origem text,
  ADD COLUMN IF NOT EXISTS nota2_em timestamptz,
  ADD COLUMN IF NOT EXISTS motivo2 text,
  ADD COLUMN IF NOT EXISTS motivo2_em timestamptz,
  ADD COLUMN IF NOT EXISTS comentario2 text,
  ADD COLUMN IF NOT EXISTS comentario2_em timestamptz;

-- novas etapas da 2ª pergunta
ALTER TABLE auditoria.csat_whatsapp DROP CONSTRAINT IF EXISTS csat_whatsapp_etapa_check;
ALTER TABLE auditoria.csat_whatsapp ADD CONSTRAINT csat_whatsapp_etapa_check CHECK (etapa IN
  ('nota', 'motivo', 'comentario', 'nota2', 'motivo2', 'comentario2', 'concluida', 'sem_resposta', 'interrompida', 'erro'));

-- nunca duas pesquisas em andamento na mesma conversa (agora contando as etapas da 2ª pergunta)
DROP INDEX IF EXISTS auditoria.ux_csatwa_em_andamento;
CREATE UNIQUE INDEX ux_csatwa_em_andamento ON auditoria.csat_whatsapp (conta_id, conversation_id)
  WHERE etapa IN ('nota', 'motivo', 'comentario', 'nota2', 'motivo2', 'comentario2');

INSERT INTO auditoria.config (chave, valor) VALUES
  ('csat_wa_p2_ativo',           '1'),
  ('csat_wa_p2_texto',           'E como você avalia o sistema/solução do problema?'),
  ('csat_wa_p2_notas',           E'😍 5 - Excelente|5\n🙂 4 - Bom|4\n😐 3 - Regular|3\n🙁 2 - Ruim|2\n😡 1 - Péssimo|1'),
  ('csat_wa_p2_motivo_ate',      '3'),
  ('csat_wa_p2_motivos',         E'Sistema lento/com erro\nCorreção demorando\nProblema de outra área\nOutro motivo|outro'),
  ('csat_wa_p2_comentario',      'altas'),     -- baixas | altas | todas | nunca
  ('csat_wa_p2_txt_motivos',     'O que aconteceu com o sistema ou a solução?'),
  ('csat_wa_p2_txt_lista_botao', 'Escolher motivo'),
  ('csat_wa_p2_txt_lista_nota',  'Avaliar'),
  ('csat_wa_p2_txt_comentario',  'Obrigado! Se quiser, conte em uma mensagem o que aconteceu.'),
  ('csat_wa_p2_txt_comentario_bom', 'Que bom! Quer deixar um comentário sobre o sistema? É só escrever aqui.'),
  ('csat_wa_p2_txt_outro',       'Pode contar em uma mensagem o que aconteceu?')
ON CONFLICT (chave) DO NOTHING;

-- 1ª pergunta no modelo da Beatriz: só troca o que ainda estiver no padrão anterior (não mexe no que foi personalizado)
UPDATE auditoria.config SET valor = E'Demorou para responder\nNão explicou/resolveu\nFui mal atendido\nOutro motivo|outro'
WHERE chave = 'csat_wa_motivos'
  AND valor = E'Demorou para responder\nNão resolveu\nExplicação confusa\nFui mal atendido\nErro/lentidão no sistema|sistema\nOutro motivo|outro';
UPDATE auditoria.config SET valor = 'nunca' WHERE chave = 'csat_wa_comentario' AND valor = 'baixas';
UPDATE auditoria.config SET valor = 'Obrigado pelo retorno! Sua avaliação vai nos ajudar a melhorar 💙'
WHERE chave = 'csat_wa_txt_final' AND valor = 'Obrigado pelo retorno! Sua avaliação vai nos ajudar a melhorar o atendimento 💙';

-- painel: colunas da 2ª pergunta no fim da view (CREATE OR REPLACE só acrescenta colunas no fim)
CREATE OR REPLACE VIEW auditoria.vw_painel_pesquisa AS
SELECT w.id, w.conta_id, w.conversation_id, w.contato_nome, w.agente_nome,
       w.etapa, w.nota, w.nota_titulo, w.rating, w.nota_origem, w.motivo, w.motivo_sistema, w.comentario,
       w.enviado_em  AT TIME ZONE 'America/Sao_Paulo'                           AS enviado_em,
       w.nota_em     AT TIME ZONE 'America/Sao_Paulo'                           AS respondido_em,
       (w.enviado_em AT TIME ZONE 'America/Sao_Paulo')::date                    AS dia,
       date_trunc('week', w.enviado_em AT TIME ZONE 'America/Sao_Paulo')::date  AS semana,
       w.lembrete_em IS NOT NULL                                                AS teve_lembrete,
       w.agente_id AS assignee_id, a.name AS atendente,
       c.team_id, COALESCE(c.inbox_id, w.inbox_id) AS inbox_id,
       w.nota2_titulo, w.rating2, w.nota2_origem, w.motivo2, w.comentario2
FROM auditoria.csat_whatsapp w
LEFT JOIN espelho.agents a ON a.id = w.agente_id
LEFT JOIN espelho.conversations c ON c.id = w.conversation_id;
