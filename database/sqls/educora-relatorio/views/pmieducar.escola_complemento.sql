-- Educora: a tabela foi excluída do i-Educar (os dados da escola vêm da pessoa jurídica). O pacote de
-- relatórios ainda a usa como alternativa (COALESCE). Visão vazia com as colunas lidas pelos relatórios.
CREATE OR REPLACE VIEW pmieducar.escola_complemento AS
SELECT NULL::integer AS ref_cod_escola,
       NULL::varchar AS nm_escola,
       NULL::numeric AS cep,
       NULL::varchar AS numero,
       NULL::varchar AS complemento,
       NULL::varchar AS email,
       NULL::numeric AS ddd_telefone,
       NULL::numeric AS telefone,
       NULL::numeric AS ddd_fax,
       NULL::numeric AS fax,
       NULL::varchar AS municipio,
       NULL::varchar AS bairro,
       NULL::varchar AS logradouro
WHERE false;
