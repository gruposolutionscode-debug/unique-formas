# Design — Evolução do cadastro de produtos (cores, arquivos 3D e imagem)

Data: 2026-12-09
Branch: `feat/produto-cores-arquivos` (a partir da `master`, desenvolvimento **local**; produção somente após teste local e "pode subir" explícito do usuário, conforme `.claude/settings.json`/CLAUDE.md)
Referência visual: imagem "Modal de Novo Produto 3D" fornecida pelo usuário (fundo escuro, detalhes laranja, seções demarcadas, dois botões Cancelar/Salvar fixos no rodapé)

## Contexto e estado atual verificado no código

- Frontend: SPA vanilla (`app.js`). O modal de produto é `openPF(mode,i)` (`app.js:275`), com modos `new`/`lot`/`edit`; estado em `PF.d` (nome, tipo, data, filamento, qtd, gramas, horas, outros, preço, obs, componentes). Salva via `savePF()` → `api('prod')`. Custo exibido por `updPF()`/`calc()`.
- Backend: `api.php` monolítico; `case 'prod'` (`api.php:507`) usa `prodVals()`/`COLS` (`api.php:340-344`). Custo de filamento = `produtos.gramas × preco_kg/1000` (um único valor por lote). Filamentos já têm `cor`/`nome_cor` (migração em `ensureSchema`).
- Banco: `produtos` é **por lote** — várias linhas compartilham o mesmo `codigo` (novo lote mantém código; renomear propaga para todos os lotes do código). Schema preguiçoso: `ensureSchema()` + DDLs em `api.php` são a fonte em runtime; `database.sql` é o molde.
- Uploads: **inexistentes hoje**. Deploy via Git (hPanel, branch `master`); `.htaccess` bloqueia `config.php`, `*.sql` e `old_files/`.

## Objetivos

1. Seção **Cores de filamento utilizadas**: até 4 cores por produto, cada uma com color picker, nome/identificação e gramas consumidas; botão remover; botão "+ Adicionar cor" desabilitado/oculto ao atingir 4; total de gramas automático (soma das cores).
2. Seção **Arquivos de impressão**: anexos `.3mf`/`.stl` (seleção pelo explorador e arrastar-e-soltar), nome/extensão/tamanho, progresso de envio, remover/substituir, baixar depois, múltiplos arquivos; validação no servidor (extensão **e** conteúdo); limite configurável (referência visual: 10MB).
3. Seção **Imagem de referência**: `.jpg/.jpeg/.png/.webp` independentes dos arquivos 3D; seleção e arrastar-e-soltar; pré-visualização antes de salvar; nome do arquivo; substituir/remover; exibição na consulta/edição do produto.
4. Reorganizar o modal na ordem: informações principais → tipo/data → filamento/qtd → cores → gramas/tempo/outros/preço → arquivos 3D → imagem → observações → resumo de custo + ações. Duas colunas em desktop, uma em telas menores, rolagem interna preservando Cancelar/Salvar acessíveis.
5. Funcionar em **cadastro e edição**: recuperar cores, arquivos e imagem existentes; adicionar/substituir/remover anexos; preservar o que não for alterado.

## Restrições e decisões (aprovadas pelo usuário)

- **Compatibilidade — "Gramas gastas (bandeja)"**: se houver cores com gramas, a **soma das cores vira** `produtos.gramas` ao salvar (uma única fonte para o custo). Sem cores, o campo manual continua como hoje. Nenhuma alteração em `calc()`/custo.
- **Armazenamento de arquivos**: diretório `uploads/` no servidor, **fora do acesso web direto** (`.htaccess` negando acesso direto), nomes aleatórios não adivinháveis, arquivos originais preservados sem modificação. Nada de BLOB/texto no banco.
- **Acesso aos arquivos**: somente por endpoint autenticado com permissão (`produtos` ver/editar), servindo o arquivo com headers seguros (`Content-Disposition`, `nosniff`). A imagem pode ser exibida via esse endpoint autenticado (não URL pública).
- **Segurança**: validação no servidor por extensão **e** assinatura/conteúdo (magic bytes: ZIP para 3MF, texto/binário para STL conforme o tipo); limites de tamanho; falha de upload não deixa o produto inconsistente (transação/rollback onde couber; anexos órfãos tratados na remoção).
- **Migrations**: seguir o padrão atual — DDL em `ensureSchema()`/`CONSIGNADOS_DDL`-equivalente no `api.php` + espelho em `database.sql`.
- **Permissões**: novas ações exigem sessão + `requirePerm(..., 'produtos', ...)`; CSRF nas ações que modificam dados (padrão existente).
- **Fora de escopo**: não alterar regras de negócio de vendas/estoque/consignados, não refatorar `api.php`/`app.js`, não mexer em componentes fora do modal de produto.

## Abordagens consideradas

1. **Uploads no servidor + endpoint autenticado (ESCOLHIDA)** — simples, sem custo, adequado ao shared hosting; exige cuidar de `.htaccess`/permissões de escrita da pasta.
2. BLOB no banco — descartada: prompt proíbe binário em campo de texto; incha backups e o `load`.
3. Armazenamento externo (S3/compatível) — descartada: segredos/custo/complexidade desnecessários neste estágio.

## Desenho das tabelas

- `produto_cores` — `id`, `produto_id` (FK → `produtos.id` ON DELETE CASCADE), `ordem` (1–4), `cor` VARCHAR(7) hex, `nome_cor` VARCHAR(60), `gramas` DECIMAL(10,2), timestamps. Unicidade por `(produto_id, ordem)`; limite de 4 validado no front **e** no back.
  - Decisão de lote: cores pertencem à linha de lote (`produtos.id`). "Novo lote" começa sem cores copiadas (o usuário adiciona as do novo lote); "Alterar lote" edita as cores daquele lote. Renomear o produto continua propagando o nome para todos os lotes do código (comportamento atual preservado).
- `produto_arquivos` — `id`, `produto_id` (FK CASCADE), `tipo` ENUM('modelo','imagem'), `nome_original`, `caminho` (relativo/nome gerado), `mime`, `tamanho` INT, `criado_em`. Imagem: no máximo 1 por lote validada no back (substituir = apagar anterior). Modelos: múltiplos.
- Exclusão de lote (`delprod`): remover também os arquivos físicos dos anexos do lote (composição com o fluxo atual de `exclusoes`).

## Endpoints (padrão `?a=` existente)

- `prod` (existente, estendido): aceitar `cores[]` no payload; na mesma transação de criar/editar/novo lote, substituir as cores do lote e gravar `gramas` = soma das cores quando houver cores com gramas > 0 (senão o valor manual).
- `prod_arquivo` (nova ação, POST multipart + CSRF via header existente):
  - `op=upload` — recebe `produto_id` (ou arquivo pendente antes de salvar um produto novo — ver fluxo abaixo), arquivo e tipo; valida extensão/conteúdo/tamanho; move para `uploads/` com nome aleatório; grava metadados.
  - `op=download` / `op=ver` — serve o arquivo após `requirePerm ver/editar`; para imagem, inline; para modelo, attachment.
  - `op=remover` — apaga registro + arquivo físico.
- Fluxo para **produto novo**: anexos selecionados no modal ficam como **pendentes no navegador** (sem envio) e são enviados **após** o `prod` retornar o `id` — ou via upload imediato com `produto_id` temporário. Decisão de implementação: enviar após salvar o produto (sequência: salvar produto → enviar anexos pendentes com progresso → se um anexo falhar, manter o produto e reportar o anexo falho, sem rollback total destrutivo). Para **edição**, upload/remove atuam imediatamente sobre o lote já salvo.

## Frontend (modal, seguindo a imagem de referência)

- Reorganizar `openPF()` nas seções do prompt, mantendo o `pfbox` expandido e rolagem interna (`.mbox` com `overflow-y:auto` na área do formulário; rodapé Cancelar/Salvar fixo).
- Seção de cores: cards numerados com círculo de cor (color picker nativo), nome, input de gramas com sufixo `g`, botão remover (lixeira); "+ Adicionar cor" some/desabilita em 4; total `Total de filamento: XX g` recalculado ao adicionar/remover/editar.
- Seção de arquivos 3D: dropzone tracejada (clique e arrastar-e-soltar `.3mf/.stl`), badge `3MF / STL`, lista com nome/tamanho/status (progresso via `XMLHttpRequest`/`fetch` com progresso quando aplicável, senão barra indeterminada), baixar e remover; validação de extensão/tamanho no front como primeira barreira.
- Seção de imagem: preview (miniatura) quando existir, dropzone "Adicionar imagem do produto — JPG, JPEG, PNG ou WEBP — até 2MB", substituir/remover; exibir a imagem ao consultar/editar.
- Responsivo: grade de 2 colunas no desktop; 1 coluna em telas menores (`style.css`).

## Validação e testes (obrigatórios do prompt)

1. Cadastro com 1, 2, 3 e 4 cores; bloqueio da 5ª (front e back).
2. Total de gramas = soma das cores; `produtos.gramas` gravado igual à soma ao salvar.
3. Upload `.3mf` e `.stl` válidos; arquivo inválido (extensão trocada/conteúdo inválido/tamanho excedido) rejeitado no servidor sem corromper o cadastro.
4. Upload/preview/substituição/remoção de imagem; imagem exibida na edição.
5. Edição com anexos existentes (recuperar cores/arquivos/imagem; adicionar/substituir/remover; preservar intactos).
6. Persistência após F5; download autenticado dos modelos; acesso direto a `uploads/` negado.
7. Produtos antigos sem cores/anexos: abrir e salvar sem alteração de comportamento/custo.
8. Exclusão de lote remove anexos físicos sem erro.

Ambiente de teste: Docker local (`localhost:8080`). Nada vai para produção sem o usuário testar e dizer "pode subir".

## Arquivos previstos

- `api.php` — DDL/migração (`produto_cores`, `produto_arquivos`, coluna/índices), `prod` estendido (cores + gramas), nova ação `prod_arquivo` (upload/download/ver/remover), limpeza em `delprod`, `.htaccess` gerado para `uploads/` se necessário.
- `app.js` — seções novas no modal `openPF()`, estado de cores/anexos/imagem em `PF`, upload com progresso, dropzones, preview, integração com `savePF()`.
- `style.css` — estilos das seções/cards/dropzones (fundo escuro + laranja existentes).
- `database.sql` — espelho das tabelas novas.
- `uploads/.htaccess` (ou regra equivalente) — negar acesso direto.
- `CONTINUITY.md`/`ROADMAP.md` — atualização ao concluir (protocolo do projeto).

## Riscos e notas

- `upload_max_filesize`/`post_max_size` do PHP no shared hosting podem limitar abaixo de 10MB — o limite efetivo configurável deve respeitar o `php.ini` do servidor (detectar via `ini_get` e exibir o menor limite).
- Permissão de escrita em `uploads/` no deploy via Git: a pasta precisa existir no servidor/pacote e ser gravável; fora do versionamento de conteúdo (apenas `.htaccess`/placeholder versionados).
- Edição de nome continua propagando para todos os lotes do código (comportamento atual); cores/anexos são por lote.
