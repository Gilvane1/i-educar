-- Educora: o módulo de transporte escolar foi retirado do i-Educar. A Ficha do aluno ainda faz
-- LEFT JOIN nesta tabela; visão vazia para o relatório sair (transporte aparece em branco).
CREATE OR REPLACE VIEW modules.transporte_aluno AS
SELECT NULL::integer AS aluno_id,
       NULL::integer AS responsavel,
       NULL::integer AS ref_cod_ponto_transporte_escolar,
       NULL::integer AS ref_idpes_destino,
       NULL::varchar AS observacao,
       NULL::timestamp AS updated_at,
       NULL::timestamp AS created_at
WHERE false;
