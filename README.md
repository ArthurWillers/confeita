# Confeita

Sistema interno para confeitaria caseira, pensado para usar no celular e no computador. Substitui o caderno de encomendas com fonte grande, botões fáceis de tocar, português simples e instalação na tela inicial (PWA).

Foi feito para um único confeiteiro que vende pelo WhatsApp. Trabalha com uma conta só (sem cadastro público) e gera mensagens prontas para abrir direto no WhatsApp (`wa.me`).

## O que o sistema faz

- **Configuração inicial guiada**: no primeiro acesso, cria sua conta e pede os dados da confeitaria (nome, WhatsApp, chave Pix, recebedor, cidade, dias e limite diário).
- **Início (caderno do dia)**: encomendas de hoje e amanhã, quem deve sinal, quem deve restante, alertas de estoque, rifa em andamento e vendas brutas do mês.
- **Clientes**: busca por nome ou telefone, observações, aniversário, link para WhatsApp e histórico com quantidade de cada item.
- **Produtos, insumos e receitas**: cadastro por preço e peso da embalagem. Mudou o preço da embalagem, o custo das receitas recalcula sozinho. Mostra em reais quanto custa, por quanto vende e quanto sobra.
- **Compras e estoque**: registro de compras com fornecedor, comparação de onde é mais barato por kg/litro/unidade, baixa automática na produção, botão Acabou com confirmação e desfazer, ajuste com motivo e lista de compras pronta para mandar no WhatsApp.
- **Encomendas e agenda**: calendário semanal e mensal com lotação por dia e dias de folga, status completo (Pedido, Confirmado, Em preparo, Pronto, Entregue e Cancelado), confirmação antes de voltar etapa e baixa de pagamento restante.
- **Pix local sem taxa**: gera QR Code e copia-e-cola (BR Code) com valor exato do sinal ou do restante, usando sua chave Pix.
- **Rifa / Pix premiado**: vários prêmios (vinculados a produto com custo da receita ou dinheiro), grade de números separando pagos, reservados e livres, sorteio sem repetir ganhador e texto editável para WhatsApp.
- **Cardápio em PDF**: formato estreito e alto pensado para WhatsApp, com categoria, foto grande do produto, preço em destaque, horário de Brasília e prévia visual idêntica ao PDF.
- **Relatórios**: separa recebido no caixa, lucro real (caixa recebido menos compras pagas), vendas brutas, lucro estimado da ficha técnica e contas a receber, com ranking de produtos e clientes, exportação CSV e impressão.
- **Importar, exportar e backup**: importação CSV de clientes, insumos, produtos e receitas com prévia linha a linha, e backup completo do banco SQLite em um clique.

## Como subir com Laravel Sail

Você precisa do Docker instalado.

```bash
cp .env.example .env
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate
./vendor/bin/sail artisan storage:link
./vendor/bin/sail npm run build
```

O `compose.yaml` sobe dois serviços: o app (`laravel.test` com PHP 8.6 e SQLite) e o worker de filas (`queue`), usado para gerar o PDF do cardápio e otimizar fotos.

Acesse `http://localhost`. Como o banco começa sem usuários, o primeiro acesso abre direto na configuração inicial para criar sua conta e configurar a confeitaria.

## Como instalar no celular (PWA)

Abra o endereço do servidor no navegador do celular (na mesma rede Wi-Fi ou no seu domínio HTTPS):

- **Android (Chrome)**: toque nos três pontinhos no canto superior e escolha **Instalar app** ou **Adicionar à tela inicial**.
- **iPhone (Safari)**: toque em **Compartilhar** (quadrado com seta) e escolha **Adicionar à Tela de Início**.

O Confeita abre em tela cheia, sem a barra do navegador.

## Como importar CSV a partir de foto do caderno (via LLM)

1. No Confeita, abra **Importar CSV** e escolha o tipo (Clientes, Insumos, Produtos ou Receitas).
2. Baixe o modelo CSV da aba escolhida para ver as colunas exatas.
3. Tire uma foto do caderno e envie para uma LLM (ChatGPT, Gemini, Claude) junto com o modelo e este pedido:

```text
Organize os dados da foto neste exato formato CSV (separado por ponto e vírgula, com o mesmo cabeçalho):
[cole aqui o cabeçalho e a linha de exemplo do modelo CSV]

Regras:
- Não invente valores que não estejam na foto.
- Use vírgula para centavos (ex: 45,00).
- Deixe em branco o que não aparecer na foto.
- Devolva apenas o texto CSV.
```

4. No Confeita, cole o texto CSV (ou envie o arquivo `.csv`) e toque em **Conferir prévia antes de importar**.
5. O sistema aponta erros e duplicados (tanto no próprio arquivo quanto já cadastrados) antes de salvar.

Importe na ordem: **Insumos**, depois **Produtos** e por fim **Receitas**.

## Backup e restauração

- **Pela tela**: abra **Importar CSV** e toque em **Baixar backup completo (.sqlite)**. Guarde esse arquivo em local seguro (Google Drive, pendrive ou outro computador).
- **Pelo terminal (backup)**:

```bash
./vendor/bin/sail artisan confeita:backup
```

Os arquivos ficam salvos em `storage/app/backups/`.

- **Pelo terminal (restaurar)**:

```bash
./vendor/bin/sail artisan confeita:restore storage/app/backups/nome-do-arquivo.sqlite
```

Antes de substituir o banco atual, o comando cria uma cópia de segurança automática na mesma pasta.

## Limpeza de dados de teste

Se precisar remover registros marcados como `TESTE`, `QA` ou dados de exemplo, sem apagar registros reais ou sem marcação:

```bash
./vendor/bin/sail artisan confeita:clean-test-data
```

## Rodar testes e checagens

```bash
./vendor/bin/sail test --compact
./vendor/bin/sail bin pint --dirty --format agent
./vendor/bin/sail npm run build
```

## Dependências além do Laravel

Além do Laravel 13, Livewire 4, Fortify e Flux Free:

- **`chillerlan/php-qrcode`** (MIT): gera o QR Code do Pix em SVG direto no servidor, sem API externa.
- **`barryvdh/laravel-dompdf`** (MIT): transforma a página HTML do cardápio em PDF para enviar no WhatsApp.

O restante (cálculo de receita, BR Code Pix com CRC16, links de WhatsApp, rifa, sorteio, CSV, estoque e backup) é PHP direto.

## Licença

Distribuído sob a licença [MIT](LICENSE).
