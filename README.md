# Asaas para Maho Commerce

Integração de pagamentos para Maho Commerce. **Em desenvolvimento: não está homologada para produção.** Pix, boleto, cartão de crédito e assinatura por boleto são desativados por padrão.

## Requisitos e instalação

PHP 8.3 ou superior com cURL e Maho 26.9 ou superior. Depois que o pacote estiver publicado no Packagist, instale a versão homologada pelo Composer e execute os procedimentos de atualização e limpeza de cache do Maho. Enquanto não houver uma versão publicada e testada, não instale este módulo em uma loja de produção.

## Configuração

Em **Sistema → Configuração → Vendas → Formas de pagamento → Asaas**, escolha sandbox ou produção e configure separadamente as chaves da API e o token do webhook. Os segredos cadastrados no painel são criptografados. Como alternativa, forneça `ASAAS_SANDBOX_API_KEY` e `ASAAS_PRODUCTION_API_KEY` ao processo PHP; variáveis não vazias têm precedência sobre as chaves cadastradas no painel. O módulo não carrega arquivos `.env` por conta própria.

Ative cada meio individualmente somente após testar o fluxo. O ambiente padrão é sandbox. Para o webhook, crie um token exclusivo, diferente da chave de API, e use o mesmo valor no painel do Maho e no Asaas. Configure o endereço HTTPS público `https://SUA-LOJA/maho_asaas/webhook?store=CODIGO_DA_LOJA` para os eventos de cobrança. URLs locais, como `.test`, não podem receber notificações externas sem um túnel público. O token é validado pelo cabeçalho `asaas-access-token` e a cobrança é novamente consultada na API antes de atualizar o pedido.

Cartão direto envia os dados pelo servidor da loja ao Asaas para tokenização; não grava número nem código de segurança. Isso amplia o escopo PCI da loja e exige HTTPS, proteção adequada da infraestrutura e revisão de logs. A tokenização em produção depende de habilitação pelo Asaas.

## Operação e limites conhecidos

As cobranças são criadas após o pedido ser salvo. Uma resposta incerta bloqueia nova tentativa automática; confira o pedido e a cobrança no Asaas antes de qualquer intervenção. A assinatura é por boleto e seu aceite informa valor e periodicidade. Cobranças recorrentes posteriores não geram novos pedidos automaticamente. Até existir cancelamento integrado e conciliado, **cancele a assinatura diretamente no Asaas**: cancelar o pedido no Maho não encerra a recorrência. Estornos e cancelamentos remotos não geram crédito ou cancelamento local automaticamente e precisam de conciliação manual. Parcelamentos só são faturados quando as parcelas forem confirmadas.

## Testes

Execute os arquivos `tests/*Test.php` em processos PHP separados. `tests/SandboxSmoke.php` é opcional e cria e remove cliente e cobranças de teste no sandbox: execute somente com `ASAAS_RUN_SANDBOX_TESTS=1` e `ASAAS_SANDBOX_API_KEY` configurada. O teste não usa produção. Mesmo quando esses testes passam, valide o checkout no navegador e o webhook em um endereço público antes de usar o módulo.
