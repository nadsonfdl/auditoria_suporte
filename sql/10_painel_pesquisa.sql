-- =====================================================================
-- 10 — Tela "Pesquisa" do painel: respostas da pesquisa no WhatsApp com os
-- mesmos filtros das outras telas (dia, atendente, time, caixa). Idempotente.
-- A conta é filtrada no PHP (só a conta da auditoria aparece no painel).
-- =====================================================================
CREATE OR REPLACE VIEW auditoria.vw_painel_pesquisa AS
SELECT w.id, w.conta_id, w.conversation_id, w.contato_nome, w.agente_nome,
       w.etapa, w.nota, w.nota_titulo, w.rating, w.nota_origem, w.motivo, w.motivo_sistema, w.comentario,
       w.enviado_em  AT TIME ZONE 'America/Sao_Paulo'                           AS enviado_em,
       w.nota_em     AT TIME ZONE 'America/Sao_Paulo'                           AS respondido_em,
       (w.enviado_em AT TIME ZONE 'America/Sao_Paulo')::date                    AS dia,
       date_trunc('week', w.enviado_em AT TIME ZONE 'America/Sao_Paulo')::date  AS semana,
       w.lembrete_em IS NOT NULL                                                AS teve_lembrete,
       w.agente_id AS assignee_id, a.name AS atendente,
       c.team_id, COALESCE(c.inbox_id, w.inbox_id) AS inbox_id
FROM auditoria.csat_whatsapp w
LEFT JOIN espelho.agents a ON a.id = w.agente_id
LEFT JOIN espelho.conversations c ON c.id = w.conversation_id;
