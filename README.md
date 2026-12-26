# Confeita

Sistema interno para confeitaria caseira feito para rodar no celular. Substitui o caderno de encomendas sem virar painel de empresa grande: fonte grande, botões fáceis de tocar, português simples e instalação direta na tela inicial do celular (PWA).

A ideia nasceu para uso real de um único confeiteiro que vende pelo WhatsApp. Por isso o app trabalha com uma conta só (sem cadastro aberto e sem permissões complexas) e abre mensagens prontas direto no WhatsApp (`wa.me`).

## O que vem pronto

- **Configuração inicial guiada**: uma pergunta por tela (nome da confeitaria, seu nome, WhatsApp, chave Pix, o que você vende, dias e limite por dia). Dá para pular e refazer quando quiser.
- **Clientes**: busca por nome ou telefone, observações, aniversário, link direto pro WhatsApp e histórico de encomendas.
- **Produtos e custo da receita**: ingredientes, embalagem, gás/energia, rendimento e margem sugerida. Mostra na hora quanto custa fazer, por quanto você vende e quanto sobra.
- **Encomendas e agenda**: filtros por hoje, semana e status, aviso quando o dia atinge o limite configurado, sinal opcional e troca rápida de status.
- **Pix sem custo de intermediário**: gera QR Code e copia-e-cola (BR Code) com valor exato do sinal ou do restante, direto da sua chave Pix.
- **Mensagens prontas de WhatsApp**: confirmação, cobrança do sinal com Pix, lembrete de retirada/entrega e agradecimento.
- **Rifa / Pix premiado**: grade grande de números (livre, reservado, pago), Pix por comprador, resumo do arrecadado e sorteio seguro apenas entre os números pagos.
- **Cardápio em PDF**: gerado em segundo plano (fila) a partir dos produtos marcados como disponíveis, pronto para mandar no WhatsApp.
- **Relatórios simples**: vendas do mês, encomendas dos próximos 7 dias, sinais a receber e ranking de quem mais compra (por valor ou por quantidade de pedidos).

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

O `compose.yaml` sobe dois serviços: a aplicação (`laravel.test` com PHP 8.6 e SQLite) e o worker de filas (`queue`) para gerar o PDF do cardápio e otimizar fotos sem travar a tela.

Acesse `http://localhost`. No primeiro acesso, o sistema abre direto na configuração inicial para criar sua conta e configurar a confeitaria (com opção de carregar dados de exemplo).

Se preferir popular o banco direto via seeder (`./vendor/bin/sail artisan migrate --seed`), a conta de teste criada é:

- **E-mail**: `contato@confeita.local`
- **Senha**: `confeita123`

Troque a senha em **Mais → Minha conta** antes de usar de verdade.

### Rodar testes e checagens

```bash
./vendor/bin/sail test --compact
./vendor/bin/sail bin pint --dirty --format agent
./vendor/bin/sail bin phpstan analyse --memory-limit=512M
```

## Como instalar no celular (PWA)

Abra o endereço do servidor no navegador do celular (na mesma rede Wi-Fi ou no seu domínio HTTPS):

- **Android (Chrome)**: toque nos três pontinhos no canto superior e escolha **Instalar app** ou **Adicionar à tela inicial**.
- **iPhone (Safari)**: toque no botão **Compartilhar** (quadrado com seta) e escolha **Adicionar à Tela de Início**.

O Confeita abre em tela cheia, sem barra do navegador.

## Dependências adicionadas

Além do Laravel 13, Livewire 4, Fortify e Flux Free que já vêm no projeto, só entraram duas bibliotecas:

- **`chillerlan/php-qrcode`** (MIT, manutenção ativa): gera o QR Code do Pix em SVG direto no servidor, sem precisar de API externa nem custo por cobrança. Fazer codificação Reed-Solomon/QR à mão não faz sentido.
- **`barryvdh/laravel-dompdf`** (MIT, manutenção ativa): converte a view HTML do cardápio em PDF pronto para enviar no WhatsApp. Montar layout PDF com imagem e acentuação na mão seria frágil e difícil de manter.

Todo o resto (cálculo de receita, BR Code Pix + CRC16, links de WhatsApp, rifa e sorteio) é PHP direto.

## Licença

Distribuído sob a licença [MIT](LICENSE).
