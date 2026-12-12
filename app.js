const API='api.php';
let S={cfg:{ed:7,dd:15,tx:0,ma:50,mm:30,em:0},fil:[],prod:[],vendas:[],aj:[],cli:[],ex:[],hev:[],vok:true,sel:0,sp:'',sq:0},tab='painel';
let F={q:''},keep=-1;
let FP={tipo:'hoje',a:'',b:''};
let sortCol=null, sortDir='asc';
let tema=localStorage.getItem('tema')||(window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light');
let csrfToken=null;
async function api(a,body){
  // Garante token CSRF para requisicoes que modificam dados
  if(body&&!csrfToken){
    try{const d=await fetch(API+'?a=csrf-token',{credentials:'same-origin'});const j=await d.json();csrfToken=j.csrf_token;}catch(e){}
  }
  const headers={'X-Requested-With':'fetch','Content-Type':'application/json'};
  if(csrfToken)headers['X-CSRF-Token']=csrfToken;
  let r=await fetch(API+'?a='+a,{method:body?'POST':'GET',credentials:'same-origin',headers,body:body?JSON.stringify(body):undefined});
  let d={};try{d=await r.json()}catch(e){}
  // Fallback: se POST for rejeitado (403) pelo servidor, tenta via GET com os
  // mesmos parametros na query string. Ajuda em hosts que bloqueiam POST a PHP.
  if (r.status === 403 && body) {
    const qs = new URLSearchParams(body).toString();
    r = await fetch(API + '?a=' + a + '&' + qs, {method:'GET',credentials:'same-origin',headers:{'X-Requested-With':'fetch'}});
    d = {}; try { d = await r.json() } catch(e) {}
  }
  if(r.status==401&&a!='login'){showLogin();throw new Error('login')}
  if(!r.ok)throw new Error(d.erro||('Erro '+r.status));
  return d;
}
function notify(t,tipo='erro'){const e=document.getElementById('toast');e.textContent=t;e.className='notify-'+tipo;e.style.display='block';clearTimeout(notify.t);notify.t=setTimeout(()=>e.style.display='none',5000)}
const fmtTam=b=>{b=+b||0;if(b<1024)return b+' B';if(b<1048576)return (b/1024).toFixed(1).replace('.',',')+' KB';return (b/1048576).toFixed(1).replace('.',',')+' MB';};
// Upload de anexo de produto (modelo/imagem) com progresso via XMLHttpRequest
function pfUploadArq(produtoId,tipo,file,onProg){
  return new Promise((resolve,reject)=>{
    const fd=new FormData();
    fd.append('produto_id',produtoId);fd.append('tipo',tipo);fd.append('arq',file);
    const xhr=new XMLHttpRequest();
    xhr.open('POST',API+'?a=prod_arq&op=upload');
    xhr.setRequestHeader('X-Requested-With','fetch');
    xhr.withCredentials=true;
    if(csrfToken)xhr.setRequestHeader('X-CSRF-Token',csrfToken);
    xhr.upload.onprogress=e=>{if(e.lengthComputable&&onProg)onProg(Math.round(e.loaded/e.total*100));};
    xhr.onload=()=>{let d={};try{d=JSON.parse(xhr.responseText);}catch(err){}if(xhr.status>=200&&xhr.status<300&&d.ok)resolve(d.arq);else reject(new Error(d.erro||('Erro '+xhr.status)));};
    xhr.onerror=()=>reject(new Error('Falha de conexão no upload.'));
    xhr.send(fd);
  });
}
async function pfRemoverArq(id){
  return api('prod_arq',{op:'remover',id});
}
const fail=e=>{if(e.message!='login')notify('Não foi possível salvar: '+e.message)};

function aplicarTema(){document.documentElement.setAttribute('data-theme',tema);}
function toggleTema(){tema=tema==='dark'?'light':'dark';localStorage.setItem('tema',tema);aplicarTema();render();}
async function persist(g,i,ren){
  try{
    if(g=='cfg')await api('cfg',S.cfg);
    else if(g=='fil')await api('fil',{fil:S.fil,ren:ren});
    else if(g=='prod'){const p=S.prod[+i],r=await api('prod',p);p.id=r.id;if(r.cod)p.cod=r.cod}
  }catch(e){fail(e)}
}
function showLogin(){
  document.getElementById('nav').innerHTML='';
  document.getElementById('app').innerHTML=''
  + '<div class="login-wrap">'
  + ' <div class="login-card">'
  + '  <div class="login-header">'
  + '    <img src="assets/logo-unique.png" alt="Unique Formas" class="login-logo">'
  + '    <h2 class="login-titulo">Bem-vindo de volta!</h2>'
  + '    <p class="login-sub">Acesse sua conta para continuar.</p>'
  + '  </div>'
  + '  <div class="login-corpo">'
  + '    <div class="login-field">'
  + '      <label>Usuário ou e-mail</label>'
  + '      <input type="text" id="lusu" autocomplete="username" placeholder="seu usuário ou e-mail">'
  + '    </div>'
  + '    <div class="login-field">'
  + '      <label>Senha</label>'
  + '      <div class="login-senha">'
  + '        <input type="password" id="lsenha" autocomplete="current-password" placeholder="Sua senha">'
  + '        <button type="button" id="lmostrar" class="login-toggle" title="Mostrar senha" aria-label="Mostrar senha">👁️</button>'
  + '      </div>'
  + '    </div>'
  + '    <div class="login-linha">'
  + '      <label class="login-lembrar"><input type="checkbox" id="lembrar"> Lembrar acesso</label>'
  + '      <a href="#" id="lrecuperar" class="login-link">Esqueceu a senha?</a>'
  + '    </div>'
  + '    <button type="button" id="login" class="login-botao"><span id="lspinner" style="display:none"></span>Entrar</button>'
  + '    <span id="lerr" class="login-erro"></span>'
  + '    <span id="lok" class="login-sucesso"></span>'
  + '  </div>'
  + ' </div>'
  + '</div>';
  var m=document.getElementById('lmostrar'),s=document.getElementById('lsenha');
  m.onclick=function(){const show=s.type==='password';s.type=show?'text':'password';m.textContent=show?'🙈':'👁️';m.setAttribute('aria-label',show?'Ocultar senha':'Mostrar senha');m.title=show?'Ocultar senha':'Mostrar senha';};
  document.getElementById('lusu').focus();
  document.getElementById('lrecuperar').onclick=function(e){e.preventDefault();abrirRecuperar();};
  document.getElementById('lusu').addEventListener('keydown',function(e){if(e.key==='Enter')document.getElementById('lsenha').focus();});
  document.getElementById('lsenha').addEventListener('keydown',function(e){if(e.key==='Enter')document.getElementById('login').click();});
}
function abrirRecuperar(){
  var el=document.getElementById('modal');
  el.innerHTML='<div class="modal-conteudo" role="dialog" aria-modal="true"><h3>Redefinição de senha</h3><p>Informe seu usuário ou e-mail. O administrador será notificado e poderá redefinir sua senha em Configurações › Usuários e Permissões.</p><div class="fbar"><div class="fq"><label>Usuário ou e-mail <input type="text" id="rusu" placeholder="seu usuário ou e-mail"></label></div></div><div class="modal-botoes"><button class="b" id="rsolicitar">Solicitar redefinição</button> <button class="g" id="rfechar">Fechar</button></div><span id="rmsg"></span></div>';
  el.style.display='block';
  document.getElementById('rfechar').onclick=function(){el.style.display='none';};
  document.getElementById('rsolicitar').onclick=async function(){
    var usu=document.getElementById('rusu').value.trim();var msg=document.getElementById('rmsg');
    if(!usu){msg.textContent='Informe o usuário ou e-mail.';return;}
    api('usuarios',{op:'recuperar',usuario:usu}).then(function(){msg.textContent='Solicitação registrada. O administrador será notificado.';}).catch(function(x){msg.textContent=x.message;});
  };
}
async function boot(){
  aplicarTema();
  try{
    const st=await api('status');
    if(!st.logado)return showLogin();
    // Sempre inicia no Painel principal ao logar, independentemente da aba anterior
    tab='painel';
    await carregar();
    iniciarPollConsignados();
  }catch(e){
    if(e.message==='login')return showLogin();
    const semPermissao = String(e.message||'').includes('não tem permissão');
    document.getElementById('app').innerHTML='<div class="card"><h2>Erro ao carregar o sistema</h2><p>'+esc(e.message||'Erro desconhecido')+'</p>'+(semPermissao?'<p class="hint">Seu usuário não tem permissão para acessar o Painel. Peça ao administrador para liberar o móculo Dashboard no seu nível de acesso.</p>':'')+'<button class="b" onclick="location.reload()" style="margin-top:10px">Sair e tentar outra conta</button><p class="hint">Verifique o console do navegador (F12) para mais detalhes. Se estiver usando Docker, confirme que o container PHP e o banco MySQL estão rodando e que config.php aponta para o banco correto.</p></div>';
  }
}
const brl=n=>(+n||0).toLocaleString('pt-BR',{style:'currency',currency:'BRL'});
const pc=n=>((+n||0)*100).toFixed(1).replace('.',',')+'%';
const num=(n,d=2)=>(+n||0).toLocaleString('pt-BR',{maximumFractionDigits:d});
const esc=s=>String(s??'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));

function calc(p){
  const C=S.cfg,kg=(S.fil.find(x=>x.n===p.f)||{}).p||0,c={kg};
  // Custo de filamento por cor: cada grama usa o preco/kg do filamento daquela cor
  // (fallback: filamento principal p.f quando a cor/filamento nao resolve).
  if(Array.isArray(p.cores)&&p.cores.length){
    c.fil=p.cores.reduce((a,co)=>{
      const preco=(S.fil.find(x=>x.n===(co.filNome||p.f))||{}).p||kg||0;
      return a+(+co.gramas||0)*preco/1000;
    },0);
  }else c.fil=p.g*kg/1000;
  c.en=p.h*C.ed/24;c.dep=p.h*C.dd/24;c.out=(p.o||0)*p.q;
  c.tot=c.fil+c.en+c.dep+c.out;c.un=p.q>0?c.tot/p.q:0;c.tx=p.v*C.tx/100;
  c.lu=p.v-c.un-c.tx;c.mg=p.v>0?c.lu/p.v:0;c.lb=c.lu*p.q;c.lh=p.h>0?c.lb/p.h:0;
  const d=1-C.tx/100-C.ma/100;c.sug=d>0?c.un/d:0;
  c.st=(p.q<=0||p.g<=0||p.h<=0||p.v<=0||kg<=0)?'INCOMPLETO':c.lu<0?'PREJUÍZO':c.mg*100<C.mm?'ATENÇÃO':'OK';
  return c;
}
const st=s=>`<span class="st ${s}">${s}</span>`;
const inp=(path,v,t='n',extra='')=>`<input ${t=='n'?'type="number" step="any"':''} data-p="${path}" data-t="${t}" value="${esc(v)}" ${extra}>`;

function painel(){
  const L=S.prod.filter(p=>p.n).map(p=>({p,c:calc(p)}));
  const ok=L.filter(x=>x.c.st!='INCOMPLETO');
  const top=[...ok].sort((a,b)=>b.c.lh-a.c.lh).slice(0,8);
  const avg=ok.length?ok.reduce((s,x)=>s+x.c.mg,0)/ok.length:0;
  const alert=L.filter(x=>x.c.st!='OK').length;
  const max=Math.max(...top.map(x=>x.p.v),1);
  const bars=top.map(x=>{const cw=Math.min(x.c.un/max*100,100),lw=Math.max(Math.min(x.c.lu/max*100,100-cw),0);
    return `<div class="bar"><div style="width:170px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(x.p.n)}</div>
    <div style="flex:1;display:flex;background:#eee;height:22px"><div style="width:${cw}%;background:#424242"></div><div style="width:${lw}%;background:#f57c00"></div></div>
    <div style="width:130px;font-size:12px">${brl(x.c.un)} + ${brl(x.c.lu)}</div></div>`}).join('');
  const hojeStr=hoje();
  const ontemStr=(()=>{const d=new Date();d.setDate(d.getDate()-1);return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0')})();
  // --- Filtro de data do painel ---
  const agora=new Date();
  const semInicio=(()=>{const d=new Date(agora);d.setDate(d.getDate()-d.getDay()+(d.getDay()===0?-6:1));return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');})();
  const semFim=(()=>{const d=new Date(agora);d.setDate(d.getDate()+(7-d.getDay()));return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');})();
  const mesInicio=agora.getFullYear()+'-'+String(agora.getMonth()+1).padStart(2,'0')+'-01';
  const mesFim=(()=>{const d=new Date(agora.getFullYear(),agora.getMonth()+1,0);return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');})();
  const fa=FP.tipo==='personalizado'?(FP.a||'') : FP.tipo==='ontem'?ontemStr : FP.tipo==='semana'?semInicio : FP.tipo==='mes'?mesInicio : hojeStr;
  const fb=FP.tipo==='personalizado'?(FP.b||'') : FP.tipo==='ontem'?ontemStr : FP.tipo==='semana'?semFim : FP.tipo==='mes'?mesFim : hojeStr;
  const vendasNoPeriodo=S.vendas.filter(v=>v.st!=='devolvida' && (!fa || v.dt>=fa) && (!fb || v.dt<=fb));
  const vendasPassadas=S.vendas.filter(v=>v.st!=='devolvida' && (!fa || v.dt<fa));
  const valorVendasNoPeriodo=vendasNoPeriodo.reduce((s,v)=>s+vtot(v),0);
  const valorVendasPassadas=vendasPassadas.reduce((s,v)=>s+vtot(v),0);
  const trendPeriodo=valorVendasPassadas===0?(valorVendasNoPeriodo>0?'<span class="kpi-trend up">↑</span>':'') : trend(valorVendasNoPeriodo,valorVendasPassadas);
  const totalProdutosVendidos=vendasNoPeriodo.reduce((s,v)=>s+v.it.reduce((a,i)=>a+i.q,0),0);
  const totalConsignados=(CONS&&CONS.consignados?CONS.consignados:[]).filter(c=>c.status==='ativo' && (!fa || c.data_criacao>=fa) && (!fb || c.data_criacao<=fb)).reduce((s,c)=>s+(parseFloat(c.valor_total)||0),0);
  const totalVendas=vendasNoPeriodo.filter(v=>v.t==='venda').reduce((s,v)=>s+vtot(v),0);
  let lucroTotal=0;
  vendasNoPeriodo.forEach(v=>{v.it.forEach(i=>{const p=S.prod.find(x=>x.id===i.pid);if(p){const c=calc(p);lucroTotal+=i.q*(i.p-c.un);}})});
  const estoqueTotal=L.reduce((s,x)=>s+x.p.q+ajSum(x.p.id)-saidas(x.p.id),0);
  const corLucro=lucroTotal>=0?'#2e7d32':'#b71c1c';
  const icone=(code)=>`<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${code}</svg>`;
  const IC={'produto':'<circle cx="12" cy="12" r="10"></circle><path d="M12 8v4l3 3"></circle>','venda':'<path d="M1 12h4l5 5"></path><circle cx="19" cy="12" r="1"></circle>','lucro':'<path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"></circle>','estoque':'<line x1="7" x2="21" y1="7" y2="7"></line><line x1="7" x2="21" y1="17" y2="17"></line><line x1="7" x2="14" y1="7" y2="17"></line><line x1="14" x2="7" y1="14" y2="17"></line>'};
  const cards=[
    {t:'Produtos cadastrados',v:L.length,ic:IC.produto,cl:'#f57c00',sub:'Lotes no estoque'},
    {t:'Margem média',v:pc(avg),ic:IC.lucro,cl:avg>=C.mm?'#2e7d32':'#b71c1c',sub:'Meta: '+pc(C.mm)+'%'},
    {t:'Melhor lucro/hora',v:top[0]?brl(top[0].c.lh):'-',ic:IC.venda,cl:'#f57c00',sub:top[0]?esc(top[0].p.n):'sem produtos'},
    {t:'Produtos em alerta',v:alert,ic:IC.produto,cl:alert?'#b71c1c':'#2e7d32',sub:'Fora da meta ou prejuízo',tb:'alertas'},
    {t:'Vendas '+fa===fb?'hoje':'período',v:brl(valorVendasNoPeriodo)+' '+trendPeriodo,ic:IC.venda,cl:'#1f1f1f',sub:vendasNoPeriodo.length+' venda(s)'+(fa!==fb?' · '+fmtD(fa)+' a '+fmtD(fb):' · hoje')},
    {t:'Itens vendidos',v:totalProdutosVendidos,ic:IC.venda,cl:'#1f1f1f',sub:'Quantidade total'+(fa!==fb?' · '+fmtD(fa)+' a '+fmtD(fb):'')},
    {t:'Total em vendas',v:brl(totalVendas),ic:IC.venda,cl:'#1f1f1f',sub:'Receita (não devolvida)'+(fa!==fb?' · '+fmtD(fa)+' a '+fmtD(fb):''),tb:'vendas'},
    {t:'Total consignado',v:brl(totalConsignados),ic:IC.venda,cl:'#f57c00',sub:'Consignações ativas'+(fa!==fb?' · '+fmtD(fa)+' a '+fmtD(fb):'')},
    {t:'Pedidos ativos',v:S.vendas.filter(v=>v.t==='pedido'&&v.st==='ativa').length,ic:IC.venda,cl:'#f57c00',sub:'Pedidos aguardando entrega'+(fa!==fb?' · '+fmtD(fa)+' a '+fmtD(fb):'')},
    {t:'Brindes ativos',v:S.vendas.filter(v=>v.t==='brinde'&&v.st==='ativa').length,ic:IC.venda,cl:'#f57c00',sub:'Brindes ativos'+(fa!==fb?' · '+fmtD(fa)+' a '+fmtD(fb):'')},
    {t:'Lucro total',v:brl(lucroTotal),ic:IC.lucro,cl:corLucro,sub:'Receita − custo dos itens'+(fa!==fb?' · '+fmtD(fa)+' a '+fmtD(fb):'')},
    {t:'Estoque disponível',v:estoqueTotal,ic:IC.estoque,cl:'#1f1f1f',sub:'Saldo total de lotes',tb:'estoque'},
  ];
  const fpOpcoes=['hoje','ontem','semana','mes','personalizado'];
  const fpLabels={'hoje':'Hoje','ontem':'Ontem','semana':'Esta Semana','mes':'Este Mês','personalizado':'Personalizado'};
  const filtroHtml=`<div class="filtro-data" style="display:flex;gap:10px;align-items:flex-end;margin-bottom:14px;flex-wrap:wrap"><div class="fq"><label>Período</label><select id="pftipo">${fpOpcoes.map(o=>`<option value="${o}" ${FP.tipo===o?'selected':''}>${fpLabels[o]}</option>`).join('')}</select></div>${FP.tipo==='personalizado'?`<div class="fq"><label>De</label><input type="date" id="pfdataa" value="${FP.a}"></div><div class="fq"><label>até</label><input type="date" id="pfdatab" value="${FP.b}"></div>`:''}</div>`;
  const cardsHtml=cards.map(c=>`<div class="kpi2${c.tb?' kpi-clickable':''}" style="border-top-color:${c.cl}${c.tb?'cursor:pointer;':''}" data-tab="${c.tb||''}"><div class="k2i" style="color:${c.cl}">${c.ic}</div><div class="k2v">${c.v}</div><div class="k2l">${c.t}</div><div class="k2s">${c.sub}</div></div>`).join('');
  // Últimas 5 vendas
  const uv=[...S.vendas].filter(v=>v.st!=='devolvida').sort((a,b)=>(b.dt||'').localeCompare(a.dt||'')||b.id-a.id).slice(0,5);
  const listaVendas=uv.map(v=>`<div style="display:flex;justify-content:space-between;font-size:11px;padding:3px 0;border-bottom:1px solid var(--border)"><span>${fmtD(v.dt)} · ${esc(v.cl)}</span><b>${brl(vtot(v))}</b></div>`).join('')||'<div style="font-size:11px;color:var(--muted);padding:6px 0">Nenhuma venda ainda.</div>';
  // Últimas 5 consignações ativas
  const uc=[...S.vendas].filter(v=>v.t==='consignacao'&&v.st==='ativa').sort((a,b)=>(b.dt||'').localeCompare(a.dt||'')||b.id-a.id).slice(0,5);
  const listaConsignacoes=uc.map(v=>`<div style="display:flex;justify-content:space-between;font-size:11px;padding:3px 0;border-bottom:1px solid var(--border)"><span>${fmtD(v.dt)} · ${esc(v.cl)}</span><b>${brl(vtot(v))}</b></div>`).join('')||'<div style="font-size:11px;color:var(--muted);padding:6px 0">Nenhuma consignação ativa.</div>';
  const up=[...S.vendas].filter(v=>v.t==='pedido'&&v.st==='ativa').sort((a,b)=>(b.dt||'').localeCompare(a.dt||'')||b.id-a.id).slice(0,5);
  const listaPedidos=up.map(v=>`<div style="display:flex;justify-content:space-between;font-size:11px;padding:3px 0;border-bottom:1px solid var(--border)"><span>${fmtD(v.dt)} · ${esc(v.cl)}</span><b>${brl(vtot(v))}</b></div>`).join('')||'<div style="font-size:11px;color:var(--muted);padding:6px 0">Nenhum pedido ativo.</div>';
  const ub=[...S.vendas].filter(v=>v.t==='brinde'&&v.st==='ativa').sort((a,b)=>(b.dt||'').localeCompare(a.dt||'')||b.id-a.id).slice(0,5);
  const listaBrindes=ub.map(v=>`<div style="display:flex;justify-content:space-between;font-size:11px;padding:3px 0;border-bottom:1px solid var(--border)"><span>${fmtD(v.dt)} · ${esc(v.cl)}</span><b>${brl(vtot(v))}</b></div>`).join('')||'<div style="font-size:11px;color:var(--muted);padding:6px 0">Nenhum brinde ativo.</div>';
  return `${filtroHtml}
  <div class="kpis2">${cardsHtml}</div>
  <div class="card" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px">
    <div style="border-top:4px solid var(--accent);border-radius:6px;padding:10px;display:flex;flex-direction:column;gap:6px;background:var(--card-bg)">
      <div style="font-size:11px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.4px">Últimas vendas</div>
      <div style="flex:1;overflow:auto">${listaVendas}</div>
    </div>
    <div style="border-top:4px solid var(--warning);border-radius:6px;padding:10px;display:flex;flex-direction:column;gap:6px;background:var(--card-bg)">
      <div style="font-size:11px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.4px">Últimas consignações</div>
      <div style="flex:1;overflow:auto">${listaConsignacoes}</div>
    </div>
    <div style="border-top:4px solid #f57c00;border-radius:6px;padding:10px;display:flex;flex-direction:column;gap:6px;background:var(--card-bg)">
      <div style="font-size:11px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.4px">Últimos pedidos</div>
      <div style="flex:1;overflow:auto">${listaPedidos}</div>
    </div>
    <div style="border-top:4px solid #f57c00;border-radius:6px;padding:10px;display:flex;flex-direction:column;gap:6px;background:var(--card-bg)">
      <div style="font-size:11px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.4px">Últimos brindes</div>
      <div style="flex:1;overflow:auto">${listaBrindes}</div>
    </div>
  </div>
  <div class="card"><h2>Quem dá mais lucro por hora de impressora</h2><div class="wrap"><table class="rt">
  <tr><th>#</th><th>Produto</th><th>Custo/un</th><th>Preço/un</th><th>Lucro/un</th><th>Margem</th><th>Lucro/hora</th><th>Status</th></tr>
  ${top.map((x,i)=>`<tr><td class="c">${i+1}</td><td class="l"><b>${esc(x.p.n)}</b></td><td>${brl(x.c.un)}</td><td>${brl(x.p.v)}</td><td>${brl(x.c.lu)}</td><td>${pc(x.c.mg)}</td><td><b>${brl(x.c.lh)}</b></td><td class="c">${st(x.c.st)}</td></tr>`).join('')||'<tr><td colspan="8" class="c">Cadastre produtos na aba Produtos.</td></tr>'}
  </table></div><p class="hint">Lucro por hora = lucro da bandeja ÷ horas de impressão. Mostra o que rende mais enquanto a impressora está ocupada.</p></div>
  <div class="card"><h2>Composição do preço por unidade</h2>${bars||''}
  <div class="leg"><span><i style="background:#424242"></i>Custo</span><span><i style="background:#f57c00"></i>Lucro</span></div></div>`;
}
function openAlertasModal(){
  const m=document.getElementById('modal');
  const lista=[...S.prod].filter(p=>p.n).map(p=>({p,c:calc(p)})).filter(x=>x.c.st!=='OK');
  if(!lista.length){
    m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true" style="max-width:520px;width:92vw;max-height:none;overflow:visible;padding:14px"><h2 style="border-color:#2e7d32;margin:0 0 8px 0;font-size:15px">Produtos em alerta</h2><p style="font-size:13px;color:var(--muted);margin:0 0 10px">Nenhum produto em alerta.</p><div style="display:flex;justify-content:flex-end;margin-top:10px"><button class="g" id="acancel" style="padding:6px 16px;font-size:13px">Fechar</button></div></div>`;
    m.style.display='flex';document.getElementById('acancel').onclick=()=>{closeAlertas();render();};return;
  }
  const rows=lista.map(x=>`<tr style="font-size:12px"><td style="padding:6px 8px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><b>${esc(x.p.n)}</b><span style="color:#777;font-size:11px"> · ${esc(x.p.cod||'-')}</span></td><td class="c" style="padding:6px 8px">${st(x.c.st)}</td><td class="c" style="padding:6px 8px">${brl(x.c.un)}</td><td class="c" style="padding:6px 8px">${pc(x.c.mg)}</td><td class="c" style="padding:6px 8px">${brl(x.c.lh)}</td></tr>`).join('');
  m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true" style="max-width:720px;width:94vw;max-height:none;overflow:visible;padding:14px"><h2 style="border-color:#b71c1c;margin:0 0 8px 0;font-size:15px">Produtos em alerta (${lista.length})</h2><p style="font-size:12px;color:var(--muted);margin:0 0 10px">Lotes com status diferente de OK.</p><div style="border:1px solid var(--border);border-radius:4px;overflow:auto;max-height:400px"><table style="width:100%;border-collapse:collapse;font-size:12px"><thead><tr style="border-bottom:2px solid #b71c1c;background:var(--calc-bg)"><th style="text-align:left;padding:7px 10px">Produto</th><th class="c" style="padding:7px 10px;width:110px">Status</th><th class="c" style="padding:7px 10px;width:100px">Custo/un</th><th class="c" style="padding:7px 10px;width:90px">Margem</th><th class="c" style="padding:7px 10px;width:100px">Lucro/h</th></tr></thead><tbody>${rows}</tbody></table></div><div style="display:flex;gap:8px;justify-content:flex-end;margin-top:10px"><button class="g" id="acancel" style="padding:6px 16px;font-size:13px">Fechar</button></div></div>`;
  m.style.display='flex';document.getElementById('acancel').onclick=()=>{closeAlertas();render();};
}
function closeAlertas(){const m=document.getElementById('modal');m.style.display='none';m.innerHTML='';}

function produtos(){
  const prodList=[...S.prod].map(p=>({p,c:calc(p)}));
  if(sortCol){
    prodList.sort((x,y)=>{
      const pv=x.p[sortCol]??'', qv=y.p[sortCol]??'';
      if(sortCol==='dt')return sortDir==='asc'?(pv||'').localeCompare(qv||'') : -(pv||'').localeCompare(qv||'');
      const n=typeof pv==='number'?pv:parseFloat(String(pv))||0;
      const m=typeof qv==='number'?qv:parseFloat(String(qv))||0;
      return sortDir==='asc'?n-m:m-n;
    });
  }
  const dirIcon=sortCol?' ('+(sortDir==='asc'?'▲':'▼')+')':'';
  return `<div class="card"><h2>Produtos</h2><p class="hint">Cada linha é uma produção (lote) e cada produto tem um código único. Use <b>+ Novo produto</b> para cadastrar, <b>+ Novo lote</b> para outra produção do mesmo produto (mantém o código) e <b>Alterar</b> para corrigir um lote. Tudo é salvo no banco ao clicar em Salvar.</p>
  <p><button class="b" id="add">+ Novo produto</button></p>
  <div class="fbar"><div class="fq"><label>Buscar por produto ou código<input id="fq" type="search" placeholder="Ex.: vaso, chaveiro, P0003..." value="${esc(F.q)}" autocomplete="off"></label></div>
  <button class="g" id="fclr">Limpar filtros</button><span id="fcount" class="hint"></span></div>
  <div class="wrap pt"><table class="rt pt"><tr><th>Ações</th><th class="sortable" data-col="cod">Código${sortCol==='cod'?dirIcon:''}</th><th class="sortable" data-col="tipo">Tipo${sortCol==='tipo'?dirIcon:''}</th><th class="sortable" data-col="n">Produto${sortCol==='n'?dirIcon:''}</th>
  <th class="sortable" data-col="c.tot">Custo bandeja${sortCol==='c.tot'?dirIcon:''}</th><th class="sortable" data-col="c.un">Custo/un${sortCol==='c.un'?dirIcon:''}</th><th class="sortable" data-col="c.lu">Lucro/un${sortCol==='c.lu'?dirIcon:''}</th><th class="sortable" data-col="c.mg">Margem${sortCol==='c.mg'?dirIcon:''}</th><th class="sortable" data-col="p.v">Preço de Venda${sortCol==='p.v'?dirIcon:''}</th><th class="sortable" data-col="c.sug">Preço sugerido${sortCol==='c.sug'?dirIcon:''}</th><th class="sortable" data-col="disp">Disponível${sortCol==='disp'?dirIcon:''}</th><th class="sortable" data-col="c.st">Status${sortCol==='c.st'?dirIcon:''}</th><th>Alterar / Excluir</th></tr>
  ${prodList.map(({p,c},i)=>{const dispVal=disp(p);return `<tr>
  <td style="white-space:nowrap"><button class="sm" title="Nova produção (lote) deste mesmo produto, mantendo o código" data-clone="${i}">+ Novo lote</button></td>
  <td class="c"><b>${esc(p.cod)}</b></td>
  <td class="c"><span class="st ${p.tipo==='composto'?'ATENÇÃO':'OK'}">${p.tipo==='composto'?'Composto':'Simples'}</span></td>
  <td class="l" data-full="${esc(p.n)}" data-ft="${i}" style="cursor:pointer"><b class="pn">${esc(p.n)||'(sem nome)'}</b></td>
  <td class="calc">${brl(c.tot)}</td><td class="calc"><b>${brl(c.un)}</b></td><td class="calc"><b style="color:${c.lu<0?'#b71c1c':'inherit'}">${brl(c.lu)}</b></td>
  <td class="calc">${pc(c.mg)}</td><td class="calc">${brl(p.v)}</td><td class="calc">${brl(c.sug)}</td><td class="calc" style="font-weight:700;color:${dispVal<=0?'#b71c1c':'inherit'}">${dispVal}</td><td class="calc c">${st(c.st)}</td>
  <td class="c" style="white-space:nowrap"><button class="sm" title="Alterar os dados deste lote" data-edit="${i}">Alterar</button> <button class="del" title="Excluir este lote" data-del="${i}">Excluir</button>${p.tipo==='composto'?' <button class="sm" title="Montar este produto composto" data-montar="'+i+'">Montar</button>':''}</td></tr>`}).join('')}
  </table></div></div></div>
  <div id="ftmodal" style="display:none"></div>`;
}
// ===== Ficha t\u00e9cnica de produ\u00e7\u00e3o =====
function openFT(i){
  const p=S.prod[i];if(!p)return;
  const c=calc(p);
  const m=document.getElementById('ftmodal');
  const coresHtml=(p.cores||[]).map(cor=>`<div style="display:flex;align-items:center;gap:8px;margin-bottom:4px"><span style="display:inline-block;width:16px;height:16px;border-radius:3px;border:1px solid #999;background:${esc(cor.cor||'#f57c00')}"></span><span style="flex:1">${esc(cor.nome_cor||cor.filNome||'Filamento')}</span><span style="color:var(--muted);font-size:12px">${esc(cor.filNome||'')}</span><span class="c">${cor.gramas?cor.gramas+'g':'-'}</span></div>`).join('')||'<p style="font-size:12px;color:var(--muted)">Nenhuma cor de filamento informada.</p>';
  const arqsHtml=(p.arquivos||[]).map(arq=>`<div style="display:flex;align-items:center;gap:7px;margin-bottom:3px"><span style="color:var(--accent)">\ud83d\udcc4</span><span style="flex:1;min-width:0;font-size:12px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(arq.nome)}</span><a href="${API}?a=prod_arq&op=download&id=${arq.id}" class="b" style="padding:2px 7px;font-size:11px;line-height:1">Baixar</a></div>`).join('')||'<p style="font-size:12px;color:var(--muted)">Nenhum arquivo anexado.</p>';
  const imgHtml=p.imagem?`<div class="ft-img-group" style="display:flex;flex-direction:column;align-items:center;gap:6px;position:relative"><div class="ft-img-wrap" style="position:relative;display:inline-block;cursor:pointer;touch-action:manipulation"><img src="${API}?a=prod_arq&op=ver&id=${p.imagem.id}" alt="Refer\u00eancia" style="max-width:100%;max-height:70px;border:1px solid var(--border);border-radius:8px;object-fit:contain;background:#fafafa;display:block;margin:0 auto;transition:transform .25s ease,filter .25s ease"></div><div class="ft-img-zoom" style="position:fixed;inset:0;z-index:1050;display:none;align-items:center;justify-content:center;background:rgba(8,8,10,0.9);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);padding:env(safe-area-inset-top,12px) env(safe-area-inset-right,16px) env(safe-area-inset-bottom,12px) env(safe-area-inset-left,16px);box-sizing:border-box;-webkit-overflow-scrolling:touch"><button class="ft-img-close" style="position:fixed;top:16px;right:16px;z-index:1060;background:#fff;color:#111;border:none;border-radius:50%;width:44px;height:44px;min-width:44px;min-height:44px;cursor:pointer;font-size:19px;line-height:1;box-shadow:0 4px 12px rgba(0,0,0,.35);touch-action:manipulation">&times;</button><img src="${API}?a=prod_arq&op=ver&id=${p.imagem.id}" alt="Refer\u00eancia ampliada" style="max-width:88vw;max-height:70vh;width:auto;height:auto;object-fit:contain;border-radius:16px;box-shadow:0 30px 70px rgba(0,0,0,0.7);transform:scale(0.92);opacity:0;transition:transform .45s cubic-bezier(.23,1,.32,1),opacity .4s ease,border-radius .4s ease;touch-action:none"></div></div><div style="font-size:11px;color:var(--muted);margin-top:4px;text-align:center">${esc(p.imagem.nome||'Imagem de refer\u00eancia')}</div>`:'<p style="font-size:12px;color:var(--muted)">Nenhuma imagem de refer\u00eancia.</p>';
  m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true">
  <div class="ft-head" style="display:flex;align-items:center;justify-content:space-between;padding:10px 14px;background:var(--surface);position:sticky;top:0;z-index:2;border-bottom:1px solid var(--border);margin:-1px">
    <h2 style="margin:0;display:flex;align-items:center;gap:8px"><span style="color:var(--accent)">\ud83d\udccb</span> Ficha T\u00e9cnica \u2014 ${esc(p.n)}</h2>
  </div>
  <div class="ft-body" style="display:flex;flex-direction:column;gap:10px;padding:12px 14px;overflow-y:auto">
    <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-start">
      <div style="flex:1;min-width:250px">
        <h3 style="font-size:12px;color:var(--muted);margin:0 0 8px;letter-spacing:.06em;text-transform:uppercase">Identifica\u00e7\u00e3o</h3>
        <table style="width:100%;font-size:13px;border-collapse:collapse">
          <tr><td style="padding:3px 0;color:var(--muted);vertical-align:top">C\u00f3digo</td><td class="l" style="padding:3px 0"><b>${esc(p.cod)}</b></td></tr>
          <tr><td style="padding:3px 0;color:var(--muted);vertical-align:top">Tipo</td><td class="l" style="padding:3px 0">${p.tipo==='composto'?'Composto':'Simples'}</td></tr>
          <tr><td style="padding:3px 0;color:var(--muted);vertical-align:top">Filamento principal</td><td class="l" style="padding:3px 0">${esc(p.f||'-')}</td></tr>
          <tr><td style="padding:3px 0;color:var(--muted);vertical-align:top">Quantidade/bandeja</td><td class="c" style="padding:3px 0">${p.q}</td></tr>
          <tr><td style="padding:3px 0;color:var(--muted);vertical-align:top">Tempo de impress\u00e3o</td><td class="c" style="padding:3px 0">${p.h?p.h+' h':'-'}</td></tr>
          <tr><td style="padding:3px 0;color:var(--muted);vertical-align:top">Pre\u00e7o de venda/un</td><td class="c" style="padding:3px 0">${brl(p.v)}</td></tr>
        </table>
      </div>
      <div style="flex:1;min-width:250px">
        <h3 style="font-size:12px;color:var(--muted);margin:0 0 8px;letter-spacing:.06em;text-transform:uppercase">Custo de fabrica\u00e7\u00e3o</h3>
        <table style="width:100%;font-size:13px;border-collapse:collapse">
          <tr><td style="padding:3px 0;color:var(--muted);vertical-align:top">Custo da bandeja</td><td class="c" style="padding:3px 0">${brl(c.tot)}</td></tr>
          <tr><td style="padding:3px 0;color:var(--muted);vertical-align:top">Custo/unidade</td><td class="c" style="padding:3px 0"><b>${brl(c.un)}</b></td></tr>
          <tr><td style="padding:3px 0;color:var(--muted);vertical-align:top">Lucro/unidade</td><td class="c" style="padding:3px 0">${brl(c.lu)}</td></tr>
          <tr><td style="padding:3px 0;color:var(--muted);vertical-align:top">Margem</td><td class="c" style="padding:3px 0">${pc(c.mg)}</td></tr>
          <tr><td style="padding:3px 0;color:var(--muted);vertical-align:top">Lucro/hora</td><td class="c" style="padding:3px 0">${brl(c.lh)}</td></tr>
          <tr><td style="padding:3px 0;color:var(--muted);vertical-align:top">Pre\u00e7o sugerido</td><td class="c" style="padding:3px 0">${brl(c.sug)}</td></tr>
        </table>
      </div>
    </div>
    <h3 style="font-size:12px;color:var(--muted);margin:6px 0 8px;letter-spacing:.06em;text-transform:uppercase">\ud83c\udfa8 Cores de filamento</h3>
    <div style="border:1px solid var(--border);border-radius:8px;padding:9px">${coresHtml}</div>
    <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-start">
      <div style="flex:1;min-width:220px">
        <h3 style="font-size:12px;color:var(--muted);margin:0 0 8px;letter-spacing:.06em;text-transform:uppercase">\ud83d\udcc1 Arquivos (3MF / STL)</h3>
        <div style="border:1px solid var(--border);border-radius:8px;padding:9px">${arqsHtml}</div>
      </div>
      <div style="flex:1;min-width:220px;max-width:380px;display:flex;flex-direction:column;gap:8px">
        <h3 style="font-size:12px;color:var(--muted);margin:0;letter-spacing:.06em;text-transform:uppercase">\ud83d\uddbc\ufe0f Imagem de refer\u00eancia</h3>
        <div style="border:1px solid var(--border);border-radius:8px;padding:9px;text-align:center;flex:1;overflow:hidden;display:flex;flex-direction:column;align-items:center;justify-content:center">${imgHtml}</div>
      </div>
    </div>
    ${p.o?`<h3 style="font-size:12px;color:var(--muted);margin:10px 0 8px;letter-spacing:.06em;text-transform:uppercase">\ud83d\udccc Observa\u00e7\u00f5es</h3><div style="border:1px solid var(--border);border-radius:8px;padding:9px;background:#f5f7fa;color:var(--text);font-size:13px;white-space:pre-wrap;line-height:1.5">${esc(p.o)}</div>`:''}
  </div>
  <div class="ft-foot" style="display:flex;justify-content:flex-end;padding:10px 14px;background:var(--surface);position:sticky;bottom:0;z-index:2;border-top:1px solid var(--border);margin:-1px">
    <button class="b" id="ftclose" style="padding:6px 14px;font-size:13px">Fechar</button>
  </div>
</div>`;
  m.style.display='flex';
  m.style.position='fixed';
  m.style.inset='0';
  m.style.zIndex='1000';
  m.style.background='rgba(0,0,0,0.35)';
  m.style.alignItems='center';
  m.style.justifyContent='center';
  m.style.padding='16px';
  document.getElementById('ftclose').onclick=()=>{m.style.display='none';m.innerHTML=''};
  // Zoom moderno da imagem de referencia (hover em desktop; clique/touch em mobile)
  const wrap=m.querySelector('.ft-img-wrap');
  const zoom=m.querySelector('.ft-img-zoom');
  if(wrap&&zoom){
    const big=zoom.querySelector('img');
    const closeBtn=zoom.querySelector('.ft-img-close');
    const show=()=>{zoom.style.display='flex';requestAnimationFrame(()=>{big.style.transform='scale(1)';big.style.opacity='1';});};
    const hide=()=>{big.style.transform='scale(0.92)';big.style.opacity='0';setTimeout(()=>{zoom.style.display='none';document.removeEventListener('keydown',onEsc);},400);};
    const onEsc=(e)=>{if(e.key==='Escape'&&zoom.style.display==='flex')hide();};
    // desktop: hover abre; mobile: clique/touch abre
    wrap.addEventListener('mouseenter',show);
    wrap.addEventListener('click',show);
    // fecha com x, com clique fora da imagem (backdrop) ou com Esc
    if(closeBtn)closeBtn.addEventListener('click',hide);
    zoom.addEventListener('mousedown',(e)=>{if(e.target===zoom)hide();});
    document.addEventListener('keydown',onEsc);
  }
}

const norm=x=>String(x||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
const PT_ROWS=15;
function applyFilter(){
  const terms=norm(F.q).split(/\s+/).filter(Boolean),rows=[...document.querySelectorAll('table.pt tr')].slice(1);let n=0;
  rows.forEach((tr,i)=>{
    const p=S.prod[i];if(!p)return;
    let ok=terms.every(t=>norm(p.n+' '+p.cod).includes(t));
    if(i===keep)ok=true;
    tr.style.display=ok?'':'none';if(ok)n++;
  });
  const c=document.getElementById('fcount');if(!c)return;
  const on=terms.length;
  c.textContent=on?(n?`Mostrando ${n} de ${rows.length}`:'Nenhum produto encontrado'):`${rows.length} produtos`;
  c.style.color=on&&!n?'#b71c1c':'';
}
const hoje=()=>{const d=new Date();return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0')};
let V={t:'venda',cid:0,cl:'',dt:hoje(),obs:'',it:[],pid:'',pn:'',q:''},VF={q:'',t:'',a:'',b:''},okSale=0;
let DEL=0;
let PF=null;
const NUM=x=>parseFloat(String(x).replace(',','.'))||0;
function openPF(mode,i){
  const b=mode=='new'?null:S.prod[i];if(mode!='new'&&!b)return;
  PF={mode,id:mode=='edit'?b.id:0,cod:b?b.cod:'',lot:mode=='edit'?lcode(b):'',comp:b&&b.tipo==='composto'?(b.comp||[]).map(c=>({cod:c.cod,q:c.q})):[],cores:mode=='edit'&&b.cores?b.cores.map(c=>({cor:c.cor,nome_cor:c.nome_cor,gramas:c.gramas})):[],anexos:mode=='edit'&&b.arquivos?b.arquivos.map(a=>({id:a.id,nome:a.nome_original,tamanho:a.tamanho})):[] ,imgPend:null,imgAtual:mode=='edit'&&b.imagem?{id:b.imagem.id,nome:b.imagem.nome_original}:null,d:{
    n:b?b.n:'',dt:mode=='edit'?(b.dt||''):hoje(),f:b?b.f:(mode=='new'?'':((S.fil[0]||{}).n||'')),q:mode=='new'?'':b?b.q:1,
    g:b?b.g:'',h:b?b.h:'',o:b&&b.o?b.o:'',v:b?b.v:'',obs:mode=='edit'?(b.obs||''):'',
    tipo:b?b.tipo:'simples',ca:b&&b.ca?b.ca:0,tb:b?b.tb:'kit_virtual'}};
  const d=PF.d,lock=mode=='lot',tit={new:'Novo produto',lot:'Novo lote do produto',edit:'Alterar lote'}[mode];
  const fselSel=S.fil.find(x=>x.n===d.f)||S.fil[0];
  const fselTxt=mode=='new'?'':(fselSel?`${fselSel.n}${fselSel.cn?' · '+fselSel.cn:''}`:'');
  const f=(k,l,ex='',w='')=>`<label class="${w}">${l}<input data-pf="${k}" value="${esc(d[k])}" ${ex} autocomplete="off"></label>`;
  const nx='type="number" step="any" min="0" placeholder="0"';
  const m=document.getElementById('pmodal');
  m.innerHTML=`<div class="mbox pfbox" role="dialog" aria-modal="true" style="border-top-color:#f57c00;position:relative"><button type="button" class="pfbox-x" id="pfx" title="Fechar" aria-label="Fechar">✕</button><h2 style="display:flex;align-items:center;gap:8px"><span style="color:var(--accent)">📦</span> ${tit}</h2>
  <p class="hint" style="margin:-4px 0 10px">${PF.cod?`Código <b>${esc(PF.cod)}</b>${PF.lot?` · Lote <b>${PF.lot}</b>`:''}${mode=='lot'?' · será criado um novo lote deste produto':''}${mode=='edit'?' · alterar o nome renomeia todos os lotes deste código':''}`:'O código do produto é gerado automaticamente ao salvar.'}</p>
  <div class="pf-scroll">
  <div class="pfg">${f('n','Produto * (sempre em maiúsculas)',`maxlength="150" style="text-transform:uppercase${lock?';background:#eee':''}" ${lock?'readonly':''}`,'wide')}
  <div style="grid-column:1/-1;display:flex;align-items:flex-end;gap:18px;flex-wrap:wrap"><div style="display:flex;align-items:center;gap:10px"><span style="display:flex;flex-direction:column;font-size:12px;color:var(--muted);gap:3px">Tipo do produto<span style="display:flex;align-items:center;gap:14px;height:34px"><span style="display:flex;align-items:center;gap:4px"><input name="pf_tipo" data-pf="tipo" type="radio" value="simples" ${d.tipo!=='composto'?'checked':''}> Simples</span><span style="display:flex;align-items:center;gap:4px"><input name="pf_tipo" data-pf="tipo" type="radio" value="composto" ${d.tipo==='composto'?'checked':''} ${lock?'disabled':''}> Composto</span></span></span></div><label style="margin-left:auto;font-size:12px;color:var(--muted);display:flex;flex-direction:column;gap:3px">Data de impressão<input data-pf="dt" type="date" value="${esc(d.dt||'')}" style="height:34px;box-sizing:border-box;padding:0 10px;border:1px solid var(--border);border-radius:6px;background:var(--input-bg);color:var(--text);font-size:13px"></label></div>
  <label>Filamento<span class="sbar" style="display:block;margin:0"><input data-pff="f" id="pffil" value="${fselTxt}" placeholder="Selecione o filamento... (IMPRESSÃO COR ÚNICA)" autocomplete="off" style="height:34px;box-sizing:border-box;width:100%!important" oninput="PF.d.f=this.value.trim();const hi=document.querySelector('[data-pf=f]');if(hi)hi.value=this.value.trim();atualizaEstadoExclusivo();" onkeyup="atualizaEstadoExclusivo();" onblur="atualizaEstadoExclusivo();" onchange="atualizaEstadoExclusivo();"><div id="pffilres" class="sres"></div></span><input type="hidden" data-pf="f" value="${esc(d.f)}"></label>
  ${lock?'':`<div id="pfcomp" style="display:${d.tipo==='composto'?'block':'none'};margin:4px 0;padding:5px 7px;border:1px dashed #f57c00;border-radius:4px;background:#fff3e0"><div style="font-size:11px;color:#555;display:block;margin-bottom:2px">Componentes (selecione produtos já cadastrados)</div><div id="pfcomplist"></div><div class="fbar" style="margin-top:3px;gap:5px"><div class="fq" style="flex:1 1 200px;position:relative"><label style="font-size:11px">Componente<input data-pfc="n" type="search" placeholder="Buscar..." autocomplete="off" style="font-size:12px"></label><div id="pfcompres" class="sres"></div></div><label style="font-size:11px">Qtd<input data-pfc="q" type="number" min="1" step="1" value="1" style="width:60px;font-size:12px"></label><button class="b" id="pfaddcomp" style="padding:4px 9px;font-size:12px">+ Adicionar</button></div><div style="font-size:11px;color:#555;display:block;margin-top:4px">Custo adicional de montagem/acabamento (R$)<input data-pf="ca" type="number" step="any" min="0" value="${esc(d.ca||0)}" placeholder="0" style="width:90px;font-size:12px"></div><div style="font-size:11px;color:#555;display:block;margin-top:4px">Tipo de baixa ao vender<span style="font-weight:normal;margin-left:6px;display:flex;flex-direction:column;gap:6px"><span style="display:flex;align-items:center;gap:6px"><input name="pf_tb" data-pf="tb" type="radio" value="kit_virtual" ${d.tb!=='montagem'?'checked':''}> Kit virtual</span><span style="display:flex;align-items:center;gap:6px"><input name="pf_tb" data-pf="tb" type="radio" value="montagem" ${d.tb==='montagem'?'checked':''}> Com montagem</span></span></div></div>`}${f('q','Qtd por bandeja *','type="number" step="1" min="1" value=""')}
  <div class="pf-sec" id="pfcoresec"><h3 style="font-size:13px;color:var(--muted);margin:16px 0 8px">🎨 Cores de filamento utilizadas <span class="pf-badge">Até 4 cores</span> <span style="font-size:12px;color:#e91e63;">(IMPRESSÃO COLORIDA)</span></h3></p><div class="pf-cores" id="pfcores"></div><div class="pf-cor-foot"><button class="g" type="button" id="pfaddcor" style="padding:6px 12px;font-size:12.5px">+ Adicionar cor</button><span class="pf-cor-total">Total de filamento: <b id="pfcortot">0 g</b></span></div></div>
  <div class="pf-num-row">${f('g','Gramas gastas (bandeja)',nx)}${f('h','Tempo (horas)',nx)}${f('o','Outros custos/un (R$)',nx)}${f('v','Preço de venda/un (R$)',nx)}</div>
  <div class="pf-duas-col">
    <div class="pf-sec" style="margin-top:0"><p class="pf-sec-tit">📄 Arquivos de impressão <span class="pf-badge pf-badge-verde">3MF / STL</span></p><div class="pf-drop" id="pfdropmod"><div class="pf-drop-ico">☁️⬆️</div><b>Arraste o arquivo ou clique para selecionar</b>Formatos aceitos: .3MF e .STL<br>Tamanho máximo: 10MB</div><input type="file" id="pfmodinput" accept=".3mf,.stl" multiple hidden><div id="pfmodlist"></div><p id="pfmodprog" style="font-size:12px;color:var(--muted);min-height:14px;margin:6px 0 0"></p></div>
    <div class="pf-sec" style="margin-top:0"><p class="pf-sec-tit">🖼️ Imagem de referência</p><div class="pf-img-duas"><div id="pfimgarea"></div><div class="pf-drop" id="pfdropimg"><div class="pf-drop-ico">🖼️⬆️</div><b>Adicionar imagem do produto</b>JPG, JPEG, PNG ou WEBP<br>Tamanho recomendado: até 2MB</div></div><input type="file" id="pfimginput" accept=".jpg,.jpeg,.png,.webp" hidden><p id="pfimgprog" style="font-size:12px;color:var(--muted);min-height:14px;margin:6px 0 0"></p></div>
  </div>
  ${f('obs','Observações','maxlength="255"','wide')}</div>
  <p class="pfprev" id="pfprev"></p><p id="pferr" style="color:#b71c1c;font-size:13px;min-height:18px;margin:0 0 8px"></p>
  </div>
  <div class="pf-foot"><button class="g" id="pfcancel" onclick="closePF();return false;">Cancelar</button><button class="b" id="pfsave">Salvar</button></div></div>`;
  m.style.display='flex';updPF();setupPFComp();atualizaEstadoExclusivo();
  // Listener de input no campo filamento para reativar botao adicionar cor
  // quando o usuario apagar o valor (incluindo backspace)
  const filInput=document.getElementById('pffil');
  if(filInput){
    filInput.addEventListener('input',()=>{
      PF.d.f=filInput.value.trim();
      const hi=document.querySelector('[data-pf=f]');
      if(hi)hi.value=filInput.value.trim();
      atualizaEstadoExclusivo();
    });
    filInput.addEventListener('keyup',()=>{
      PF.d.f=filInput.value.trim();
      const hi=document.querySelector('[data-pf=f]');
      if(hi)hi.value=filInput.value.trim();
      atualizaEstadoExclusivo();
    });
    filInput.addEventListener('keydown',(e)=>{
      if(e.key==='Backspace'||e.key==='Delete'){
        setTimeout(()=>{
          PF.d.f=filInput.value.trim();
          const hi=document.querySelector('[data-pf=f]');
          if(hi)hi.value=filInput.value.trim();
          atualizaEstadoExclusivo();
        },0);
      }
    });
    filInput.addEventListener('blur',()=>{
      PF.d.f=filInput.value.trim();
      const hi=document.querySelector('[data-pf=f]');
      if(hi)hi.value=filInput.value.trim();
      atualizaEstadoExclusivo();
    });
  }
  const xBtn=document.getElementById('pfx');if(xBtn)xBtn.onclick=()=>closePF();
  const fi=m.querySelector(lock?'[data-pf=dt]':'[data-pf=n]');if(fi)fi.focus();
}
function buscaPFil(v){
  const el=document.getElementById('pffilres');if(!el)return;
  buscaSugerida(el,v,S.fil,f=>f.n+' '+(f.cn||''),f=>`<button class="sit" data-pffil="${esc(f.n)}"><span><b>${esc(f.n)}</b><small>${f.cn?esc(f.cn):'sem nome de cor'} · R$ ${f.p}/kg</small></span></button>`,'Nenhum filamento encontrado');
  el.querySelectorAll('[data-pffil]').forEach(b=>{b.onclick=function(){const nm=this.dataset.pffil,f=S.fil.find(x=>x.n===nm);PF.d.f=nm;const hi=document.querySelector('[data-pf=f]');if(hi)hi.value=nm;const ti=document.getElementById('pffil');if(ti&&f)ti.value=f.n+(f.cn?' · '+f.cn:'');el.innerHTML='';updPF();atualizaEstadoExclusivo();};});
}
const PF_CORES_MAX=4;
function pfCoresTotal(){return PF.cores.reduce((a,c)=>a+(NUM(c.gramas)||0),0);}
function atualizaEstadoExclusivo(){
  const inpFil = document.getElementById('pffil');
  const btnAddCor = document.getElementById('pfaddcor');
  const secCores = document.getElementById('pfcoresec');
  // Le valor diretamente do input para garantir que backspace/apagar funcione
  const temFilamento = !!(inpFil && inpFil.value||'').trim();
  const temCores = PF.cores.length > 0;
  console.log('atualizaEstadoExclusivo: inpFil.value=', JSON.stringify(inpFil?inpFil.value:'N/A'), 'temFilamento=', temFilamento, 'temCores=', temCores);
  // Se há filamento selecionado, desabilita adicionar/editar cores
  if(btnAddCor){
    if(temFilamento){
      btnAddCor.disabled = true;
      btnAddCor.style.opacity = '0.5';
      btnAddCor.style.cursor = 'not-allowed';
    } else {
      btnAddCor.disabled = false;
      btnAddCor.style.opacity = '';
      btnAddCor.style.cursor = '';
    }
  }
  // Se há cores adicionadas, desabilita o campo de filamento
  if(inpFil){
    if(temCores){
      inpFil.disabled = true;
      inpFil.style.opacity = '0.5';
      inpFil.style.cursor = 'not-allowed';
      inpFil.onfocus = null;
    } else {
      inpFil.disabled = false;
      inpFil.style.opacity = '';
      inpFil.style.cursor = '';
    }
  }
  // Desabilita inputs de busca de cores se houver filamento
  if(secCores && temFilamento){
    secCores.querySelectorAll('input[data-pfcorbusca]').forEach(i=>{i.disabled = true; i.style.opacity = '0.5';});
    secCores.querySelectorAll('input[data-pfcorg]').forEach(i=>{i.disabled = true; i.style.opacity = '0.5';});
    secCores.querySelectorAll('[data-pfcordel]').forEach(b=>{b.disabled = true; b.style.opacity = '0.5';});
    secCores.querySelectorAll('[data-pfcorpick]').forEach(i=>{i.disabled = true; i.style.opacity = '0.5';});
    secCores.querySelectorAll('[data-pfcornome]').forEach(i=>{i.disabled = true; i.style.opacity = '0.5';});
  } else if(secCores){
    secCores.querySelectorAll('input[data-pfcorbusca]').forEach(i=>{i.disabled = false; i.style.opacity = '';});
    secCores.querySelectorAll('input[data-pfcorg]').forEach(i=>{i.disabled = false; i.style.opacity = '';});
    secCores.querySelectorAll('[data-pfcordel]').forEach(b=>{b.disabled = false; b.style.opacity = '';});
    secCores.querySelectorAll('[data-pfcorpick]').forEach(i=>{i.disabled = false; i.style.opacity = '';});
    secCores.querySelectorAll('[data-pfcornome]').forEach(i=>{i.disabled = false; i.style.opacity = '';});
  }
  atualizaEstadoExclusivo();
}
function buscaPFCor(k,v){
  const res=document.querySelector(`[data-pfcorres="${k}"]`);if(!res)return;
  const terms=norm(v).split(/\s+/).filter(Boolean);
  if(!terms.length){res.innerHTML='';return}
  const L=buscaSugerida(res,v,S.fil,f=>f.n+' '+(f.cn||''),f=>`<button type="button" class="sit" data-pfcorfil="${esc(f.n)}" data-k="${k}"><span><b>${esc(f.cn||f.n)}</b><small>${esc(f.n)} · R$ ${f.p}/kg</small></span><span class="r"><i style="display:inline-block;width:14px;height:14px;border-radius:50%;background:${esc(f.c||'#f57c00')};border:1px solid var(--border);vertical-align:middle"></i></span></button>`,'Nenhuma cor do cadastro encontrada');
  res.innerHTML+=`<button type="button" class="sit" data-pfcorfil="__custom__" data-k="${k}"><span><b>Personalizada</b><small>escolher cor e nome manualmente</small></span></button>`;
  res.querySelectorAll('[data-pfcorfil]').forEach(b=>{b.onclick=function(){
    const kk=+this.dataset.k;
    if(this.dataset.pfcorfil==='__custom__'){
      PF.cores[kk].filNome='';
      const box=document.querySelector(`[data-pfcorcustom="${kk}"]`);if(box)box.style.display='flex';
    }else{
      const f=S.fil.find(x=>x.n===this.dataset.pfcorfil);
      if(f){PF.cores[kk].filNome=f.n;PF.cores[kk].nome_cor=f.cn||'';PF.cores[kk].cor=f.c||'#f57c00';}
      const box=document.querySelector(`[data-pfcorcustom="${kk}"]`);if(box)box.style.display='none';
      const dot=document.querySelector(`[data-pfcordot="${kk}"]`);if(dot)dot.style.background=PF.cores[kk].cor||'#f57c00';
      const inp=document.querySelector(`[data-pfcorbusca="${kk}"]`);if(inp&&f){inp.value=f.n+(f.cn?' · '+f.cn:'');}
      // Apos selecionar a cor, pula para o campo de gramas logo abaixo
      const ginp=document.querySelector(`[data-pfcorg="${kk}"]`);if(ginp){ginp.focus();try{ginp.select();}catch(e){}}
    }
    res.innerHTML='';
  };});
}
function renderPFCores(){
  const el=document.getElementById('pfcores');if(!el||!PF)return;
  el.innerHTML=PF.cores.map((c,k)=>{
    const txt=c.filNome?c.filNome+(c.nome_cor?' · '+c.nome_cor:''):(c.nome_cor||'');
    const custom=!c.filNome;
    return `<div class="pf-cor-card"><div class="pf-cor-top"><span class="pf-cor-dot" data-pfcordot="${k}" style="width:26px;height:26px;border-radius:50%;flex:none;border:1px solid var(--border);background:${esc(c.cor||'#f57c00')}"></span><span style="font-weight:700;font-size:12px;color:var(--muted);flex:none">${k+1}.</span><span class="sbar" style="flex:1;min-width:0;margin:0"><input data-pfcorbusca="${k}" value="${esc(txt)}" placeholder="Buscar cor no cadastro..." autocomplete="off" style="width:100%;height:32px;box-sizing:border-box;padding:0 8px;font-size:13px;border:1px solid var(--border);border-radius:6px;background:var(--input-bg);color:var(--text)"><span class="sres" data-pfcorres="${k}"></span></span></div><div class="pf-cor-rod"><label class="pf-cor-g"><input type="number" min="0" step="any" data-pfcorg="${k}" value="${esc(c.gramas)}" placeholder="0"><small>g</small></label><button class="pf-cor-del" type="button" data-pfcordel="${k}" title="Remover cor" aria-label="Remover cor">🗑</button></div><div class="pf-cor-custom" data-pfcorcustom="${k}" style="display:${custom?'flex':'none'};align-items:center;gap:6px;margin-top:6px"><input type="color" class="pf-cor-swatch" data-pfcorpick="${k}" value="${esc(c.cor||'#f57c00')}" title="Escolher cor"><input class="pf-cor-nome" data-pfcornome="${k}" value="${esc(c.nome_cor)}" placeholder="Nome da cor" autocomplete="off"></div></div>`;
  }).join('')||'<p style="font-size:12px;color:var(--muted);margin:0">Nenhuma cor adicionada. Adicione as cores usadas neste produto.</p>';
  const tot=document.getElementById('pfcortot');if(tot)tot.textContent=(Math.round(pfCoresTotal()*100)/100)+' g';
  const add=document.getElementById('pfaddcor');if(add){const full=PF.cores.length>=PF_CORES_MAX;add.disabled=full;add.style.display=full?'none':'';}
  el.querySelectorAll('[data-pfcorbusca]').forEach(inp=>{
    const k=+inp.dataset.pfcorbusca;
    inp.oninput=function(){buscaPFCor(k,this.value);};
    inp.onfocus=function(){try{this.select();}catch(e){} buscaPFCor(k,this.value);};
  });
  el.querySelectorAll('[data-pfcorpick]').forEach(i=>{i.oninput=function(){const k=+this.dataset.pfcorpick;PF.cores[k].cor=this.value;const dot=el.querySelector(`[data-pfcordot="${k}"]`);if(dot)dot.style.background=this.value;updPF();};});
  el.querySelectorAll('[data-pfcornome]').forEach(i=>{i.oninput=function(){PF.cores[+this.dataset.pfcornome].nome_cor=this.value;};});
  el.querySelectorAll('[data-pfcorg]').forEach(i=>{i.oninput=function(){PF.cores[+this.dataset.pfcorg].gramas=this.value;const t=document.getElementById('pfcortot');if(t)t.textContent=(Math.round(pfCoresTotal()*100)/100)+' g';updPF();};});
  el.querySelectorAll('[data-pfcordel]').forEach(b=>{b.onclick=function(){PF.cores.splice(+this.dataset.pfcordel,1);renderPFCores();updPF();atualizaEstadoExclusivo();};});
}
function pfArqItemHTML(a,idx){
  const nome=a.file?a.file.name:a.nome;
  const tam=a.file?a.file.size:a.tamanho;
  const pct=a.prog!=null?a.prog:(a.id?100:null);
  const acoes=a.id?`<a class="sm" style="text-decoration:none;display:inline-flex;align-items:center" href="${API}?a=prod_arq&op=download&id=${a.id}" target="_blank" rel="noopener" title="Baixar" aria-label="Baixar">⬇</a><button class="x" type="button" data-pfarqdel="${idx}" title="Remover" aria-label="Remover arquivo">✕</button>`:`<button class="x" type="button" data-pfarqdel="${idx}" title="Remover" aria-label="Remover arquivo">✕</button>`;
  return `<div class="pf-arq-item"><span>📄</span><span class="pf-arq-nome">${esc(nome)}</span><span class="pf-arq-tam">${fmtTam(tam)}</span>${pct===100?'<span style="color:#2e7d32;font-weight:700">✔</span>':''}${acoes}</div>${pct!==null&&pct<100?`<div class="pf-arq-bar"><i style="width:${pct}%"></i></div>`:''}`;
}
function renderPFMidia(){
  if(!PF)return;
  const ml=document.getElementById('pfmodlist');
  if(ml){
    ml.innerHTML=PF.anexos.map((a,i)=>pfArqItemHTML(a,i)).join('')||'<p style="font-size:12px;color:var(--muted);margin:8px 0 0">Nenhum arquivo anexado.</p>';
    ml.querySelectorAll('[data-pfarqdel]').forEach(b=>{b.onclick=async function(){
      const i=+this.dataset.pfarqdel,a=PF.anexos[i];if(!a)return;
      if(a.id){try{await pfRemoverArq(a.id);}catch(x){return notify(x.message);}}
      PF.anexos.splice(i,1);renderPFMidia();
    };});
  }
  const ia=document.getElementById('pfimgarea');
  if(ia){
    if(PF.imgPend){
      ia.innerHTML=`<img class="pf-img-prev" src="${PF.imgPend.url}" alt="Imagem de referência"><div class="pf-arq-item"><span>🖼️</span><span class="pf-arq-nome">${esc(PF.imgPend.file.name)}</span><span class="pf-arq-tam">${fmtTam(PF.imgPend.file.size)}</span><button class="x" type="button" id="pfimgdel" title="Remover imagem" aria-label="Remover imagem">✕</button></div>`;
    }else if(PF.imgAtual){
      ia.innerHTML=`<img class="pf-img-prev" src="${API}?a=prod_arq&op=ver&id=${PF.imgAtual.id}" alt="Imagem de referência"><div class="pf-arq-item"><span>🖼️</span><span class="pf-arq-nome">${esc(PF.imgAtual.nome)}</span><button class="x" type="button" id="pfimgdel" title="Remover imagem" aria-label="Remover imagem">✕</button></div>`;
    }else{
      ia.innerHTML='<p style="font-size:12px;color:var(--muted);margin:0">Nenhuma imagem de referência.</p>';
    }
    const del=document.getElementById('pfimgdel');
    if(del)del.onclick=async ()=>{
      if(PF.imgPend){URL.revokeObjectURL(PF.imgPend.url);PF.imgPend=null;}
      else if(PF.imgAtual){try{await pfRemoverArq(PF.imgAtual.id);}catch(x){return notify(x.message);}PF.imgAtual=null;}
      renderPFMidia();
    };
  }
}
function pfAceitarArquivos(files,tipoImg){
  if(!PF)return;
  const arr=[...files];
  if(tipoImg){
    const f=arr.find(x=>/\.(jpe?g|png|webp)$/i.test(x.name));
    if(!f)return mqerr('Selecione uma imagem JPG, PNG ou WEBP.');
    if(f.size>2*1048576)return mqerr('Imagem excede 2MB.');
    if(PF.imgPend)URL.revokeObjectURL(PF.imgPend.url);
    PF.imgPend={file:f,url:URL.createObjectURL(f)};
    renderPFMidia();
    return;
  }
  let avisou=false;
  arr.forEach(f=>{
    if(!/\.(3mf|stl)$/i.test(f.name)){if(!avisou){mqerr('Apenas arquivos .3MF ou .STL são aceitos.');avisou=true;}return;}
    if(f.size>10*1048576){if(!avisou){mqerr('Arquivo excede 10MB: '+f.name);avisou=true;}return;}
    PF.anexos.push({file:f,nome:f.name,tamanho:f.size});
  });
  renderPFMidia();
}
function setupPFMidia(){
  const m=document.getElementById('pmodal');if(!m||!PF)return;
  renderPFCores();
  const add=document.getElementById('pfaddcor');
  if(add)add.onclick=()=>{
    if(PF.cores.length>=PF_CORES_MAX)return mqerr('Máximo de 4 cores por produto.');
    PF.cores.push({cor:'#f57c00',nome_cor:'',filNome:'',gramas:''});
    renderPFCores();
    const novo=document.querySelector(`[data-pfcorbusca="${PF.cores.length-1}"]`);
    if(novo)novo.focus();
  };
  renderPFMidia();
  const dm=document.getElementById('pfdropmod'),im=document.getElementById('pfmodinput');
  if(dm&&im){
    dm.onclick=()=>im.click();
    im.onchange=()=>{pfAceitarArquivos(im.files,false);im.value='';};
    ['dragenter','dragover'].forEach(ev=>dm.addEventListener(ev,e=>{e.preventDefault();dm.classList.add('over');}));
    ['dragleave','drop'].forEach(ev=>dm.addEventListener(ev,e=>{e.preventDefault();dm.classList.remove('over');}));
    dm.addEventListener('drop',e=>pfAceitarArquivos(e.dataTransfer.files,false));
  }
  const di=document.getElementById('pfdropimg'),ii=document.getElementById('pfimginput');
  if(di&&ii){
    di.onclick=()=>ii.click();
    ii.onchange=()=>{pfAceitarArquivos(ii.files,true);ii.value='';};
    ['dragenter','dragover'].forEach(ev=>di.addEventListener(ev,e=>{e.preventDefault();di.classList.add('over');}));
    ['dragleave','drop'].forEach(ev=>di.addEventListener(ev,e=>{e.preventDefault();di.classList.remove('over');}));
    di.addEventListener('drop',e=>pfAceitarArquivos(e.dataTransfer.files,true));
  }
}
function setupPFComp(){
  const m=document.getElementById('pmodal');if(!m||!PF)return;
  setupPFMidia();
  const filInp=m.querySelector('#pffil');if(filInp){filInp.oninput=function(){buscaPFil(this.value);};filInp.onfocus=function(){buscaPFil(this.value);};}
  m.querySelectorAll('[data-pf=tipo]').forEach(r=>{r.onchange=()=>{PF.d.tipo=r.value;document.getElementById('pfcomp').style.display=r.value==='composto'?'block':'none';renderPFComp();updPF();}});
  const inp=m.querySelector('[data-pfc=n]');if(inp){inp.oninput=function(){buscaPFComp(this.value);}}
  const btn=m.querySelector('#pfaddcomp');if(btn){btn.onclick=()=>{const ni=m.querySelector('[data-pfc=n]').value.trim();const nq=Math.floor(+m.querySelector('[data-pfc=q]').value||0);const p=S.prod.find(x=>x.cod&&norm(x.n+' '+x.cod).includes(norm(ni)));if(!p)return mqerr('Selecione um produto da lista.');if(nq<1)return mqerr('Informe a quantidade.');if(PF.comp.find(c=>c.cod===p.cod))return mqerr('Este componente já foi adicionado.');const dp=disp(p);if(dp<nq)return notify(`Sem saldo suficiente de "${esc(p.n)}" para montagem (disponível: ${dp}).`,'erro');PF.comp.push({cod:p.cod,q:nq});m.querySelector('[data-pfc=n]').value='';m.querySelector('[data-pfc=q]').value='1';document.getElementById('pfcompres').innerHTML='';renderPFComp();}}
  renderPFComp();
}
function renderPFComp(){
  const el=document.getElementById('pfcomplist');if(!el)return;
  let totalCusto=0, maxGeral=Infinity;
  el.innerHTML=PF.comp.length?`<table style="width:100%;font-size:12px;border-collapse:collapse"><thead><tr><th style="text-align:left">Componente</th><th style="text-align:center;width:70px">Qtd</th><th style="text-align:center;width:90px">Custo/un</th><th style="text-align:center;width:80px">Máx kits</th><th style="text-align:center;width:60px"></th></tr></thead><tbody>${PF.comp.map((c,k)=>{const p=S.prod.find(x=>x.cod===c.cod);const cu=p?calc(p).un:0;totalCusto+=cu*c.q;const dispC=p?disp(p):0;const maxK=p?Math.floor(dispC/c.q):0;if(maxK<maxGeral)maxGeral=maxK;return `<tr><td>${esc(p?p.n:c.cod)}<span style="color:#777;font-size:11px"> ${esc(p?p.cod:c.cod)}</span></td><td class="c"><input type="number" min="1" step="1" value="${c.q}" data-pfq="${k}" style="width:55px"></td><td class="c">${brl(cu)}</td><td class="c">${maxK}</td><td class="c"><button class="x" data-pfdel="${k}" aria-label="Remover componente">✕</button></td></tr>`}).join('')}</tbody><tfoot><tr><td style="text-align:right;font-weight:700">Custo total componentes:</td><td class="c" style="font-weight:700">${brl(totalCusto)}</td><td class="c"></td><td class="c" style="font-weight:700">${maxGeral===Infinity?0:maxGeral} kit(s)</td><td class="c"></td></tr></tfoot></table>`:`<p style="font-size:12px;color:#777">Nenhum componente adicionado.</p>`;
  el.querySelectorAll('[data-pfq]').forEach(i=>{i.oninput=function(){const k=+this.dataset.pfq;const p=S.prod.find(x=>x.cod===PF.comp[k].cod);const dp=p?disp(p):0;let v=Math.max(1,Math.floor(+this.value||1));if(dp>0&&v>dp){v=dp;mqerr(`Quantidade limitada ao saldo disponível de "${esc(p.n)}" (${dp}).`);}PF.comp[k].q=v;this.value=v;renderPFComp();}});
  el.querySelectorAll('[data-pfdel]').forEach(b=>{b.onclick=function(){PF.comp.splice(+this.dataset.pfdel,1);renderPFComp();}});
}
function buscaPFComp(v){
  const el=document.getElementById('pfcompres');if(!el)return;
  const m=document.getElementById('pmodal');
  buscaSugerida(el,v,S.prod,p=>p.n+' '+p.cod,p=>`<button class="sit" data-pfcp="${p.cod}"><span><b>${esc(p.n)}</b><small>${esc(p.cod)} · disp: ${disp(p)}</small></span></button>`,'Nenhum produto encontrado');
  el.querySelectorAll('[data-pfcp]').forEach(b=>{b.onclick=function(){const cod=this.dataset.pfcp;const p=S.prod.find(x=>x.cod===cod);if(PF.comp.find(c=>c.cod===p.cod))return mqerr('Este componente já foi adicionado.');const dp=disp(p);if(dp<1)return notify(`Sem saldo de "${esc(p.n)}" para montagem (disponível: ${dp}).`,'erro');PF.comp.push({cod:p.cod,q:1});m.querySelector('[data-pfc=n]').value='';document.getElementById('pfcompres').innerHTML='';renderPFComp();}});
}
function mqerr(msg){const e=document.getElementById('pferr');if(e){e.textContent=msg;e.style.display='block';e.style.visibility='visible';e.scrollIntoView({block:'nearest'});}else{notify(msg);}setTimeout(()=>{if(e)e.style.display='none';},5000);}
function closePF(){const m=document.getElementById('pmodal');m.style.display='none';m.innerHTML='';PF=null}
function updPF(){
  const el=document.getElementById('pfprev');if(!el||!PF)return;
  const d=PF.d,q=Math.floor(NUM(d.q));
  if(q<1){el.textContent='Preencha a quantidade por bandeja para ver o custo por unidade.';return}
  const custoAdicional=NUM(d.ca);
  let compCusto=0, custoProducaoUn=0;
  if(d.tipo==='composto'){
    if(!PF.comp.length){el.textContent='Adicione ao menos um componente para ver o custo por unidade.';return}
    PF.comp.forEach(cx=>{const p=S.prod.find(x=>x.cod===cx.cod);if(p)compCusto+=calc(p).un*cx.q;});
  } else {
    // Mesma regra do salvamento: soma das cores (se houver) substitui as gramas manuais
    const somaCores=pfCoresTotal();
    const gEfetivo=somaCores>0?somaCores:NUM(d.g);
    if(!(gEfetivo||NUM(d.h))){el.textContent='Preencha gramas e horas para ver o custo por unidade.';return}
    const c=calc({q,g:gEfetivo,h:NUM(d.h),o:NUM(d.o),v:NUM(d.v),f:d.f,cores:PF.cores});
    custoProducaoUn=c.un;
    // Exibe a soma das cores no campo de gramas (somente leitura visual; salva pelo backend)
    const gInp=document.querySelector('[data-pf="g"]');
    if(gInp&&somaCores>0)gInp.value=somaCores;
  }
  const custoTotalUn=custoProducaoUn+compCusto+custoAdicional;
  const tx=d.v>0?d.v*S.cfg.tx/100:0;
  const lu=d.v>0?d.v-custoTotalUn-tx:0;
  const mg=d.v>0?lu/d.v:0;
  let texto=`Custo por unidade: <b>${brl(custoTotalUn)}</b>`;
  if(d.tipo==='composto')texto+=` (componentes ${brl(compCusto)}${custoAdicional>0?' + montagem '+brl(custoAdicional):''})`;
  else texto+=` (produção ${brl(custoProducaoUn)}${custoAdicional>0?' + montagem '+brl(custoAdicional):''})`;
  if(NUM(d.v)>0)texto+=` · Lucro por unidade: <b style="color:${lu<0?'#b71c1c':'inherit'}">${brl(lu)}</b> · Margem: <b>${pc(mg)}</b>`;
  el.innerHTML=texto;
}
async function savePF(){
  const d=PF.d,er=document.getElementById('pferr'),bad=m=>{er.textContent=m};
  if(!d.n.trim())return bad('Informe o nome do produto.');
  const temCoresComGramas = PF.cores.some(c => NUM(c.gramas) > 0);
  if(!d.f && !temCoresComGramas)return bad('Informe o filamento do produto ou adicione ao menos uma cor com gramas.');
  const q=Math.floor(NUM(d.q));if(q<1)return bad('A quantidade por bandeja deve ser no mínimo 1.');
  if([d.g,d.h,d.o,d.v].some(x=>NUM(x)<0))return bad('Gramas, horas e valores não podem ser negativos.');
  if(d.tipo==='composto'&&!PF.comp.length)return bad('Produto composto deve ter pelo menos um componente.');
  const body={id:PF.id||undefined,cod:PF.mode=='lot'?PF.cod:undefined,n:d.n.trim().toUpperCase(),dt:d.dt,f:d.f,q,g:NUM(d.g),h:NUM(d.h),o:NUM(d.o),v:NUM(d.v),obs:d.obs.trim(),tipo:d.tipo,ca:NUM(d.ca),tb:d.tb,comp:PF.comp,cores:PF.cores.map(c=>({cor:c.cor,nome_cor:(c.nome_cor||'').trim(),gramas:NUM(c.gramas)}))};
  if(PF.mode=='new'){
    const ex=S.prod.find(x=>x.cod&&norm(x.n).trim()==norm(body.n).trim());
    if(ex&&confirm(`Já existe um produto chamado "${ex.n}" (código ${ex.cod}).\n\nOK = cadastrar como NOVO LOTE desse mesmo produto (mantém o código)\nCancelar = criar um produto novo, com outro código`))body.cod=ex.cod;
  }
  try{
    await persist('fil'); // garante que filamentos cadastrados estejam no banco antes de salvar o produto
    const r=await api('prod',body),mode=PF.mode;
    // Anexos/imagem pendentes (produto novo ou lote): enviar apos o salvamento, com progresso
    const novoId=r.id;
    const pendentes=PF.anexos.filter(a=>a.file);
    for(const a of pendentes){
      try{const salvo=await pfUploadArq(novoId,'modelo',a.file,p=>{a.prog=p;renderPFMidia();});a.id=salvo.id;a.file=null;}catch(x){a.erro=x.message;}
    }
    if(PF.imgPend){
      try{const salvo=await pfUploadArq(novoId,'imagem',PF.imgPend.file,p=>{const el=document.getElementById('pfimgprog');if(el)el.textContent='Enviando imagem... '+p+'%';});PF.imgAtual={id:salvo.id,nome:salvo.nome_original};PF.imgPend=null;}catch(x){const el=document.getElementById('pfimgprog');if(el)el.textContent='Falha na imagem: '+x.message;}
    }
    const falhou=PF.anexos.some(a=>a.erro);
    closePF();F={q:'',a:'',b:''};await carregar();
    if(falhou)notify('Produto salvo, mas algum arquivo não foi enviado. Reabra o produto e tente novamente.','aviso');
    else notify(mode=='edit'?'Alterações salvas.':mode=='lot'?`Novo lote criado (${r.cod}).`:`Produto salvo com o código ${r.cod}.`,'sucesso');
  }catch(x){if(x.message!='login')bad(x.message)}
}
let E={mode:'lotes',q:'',st:'',a:'',b:'',adj:null};
const ajSum=pid=>S.aj.reduce((a,x)=>x.pid==pid?a+x.q:a,0);
const outs=(pid,t)=>S.vendas.reduce((a,v)=>(v.st=='devolvida'||v.t!=t)?a:a+v.it.filter(i=>i.pid==pid).reduce((b,i)=>b+i.q,0),0);
// Consignados do modulo novo (consignado_itens): entregue/vendido/restante por lote
const consNovo=pid=>{const l=(S.consItens||[]).filter(x=>x.pid==pid);return {q:l.reduce((a,x)=>a+x.q,0),v:l.reduce((a,x)=>a+x.v,0),d:l.reduce((a,x)=>a+(x.d||0),0),r:l.reduce((a,x)=>a+(x.q-x.v-(x.d||0)),0)};};
// Vendido do consignado novo vira baixa no estoque (ajuste "Venda consignado ..."); por isso sai do Ajustes e vai para Vendido
const ajustesExclCons=pid=>(S.aj||[]).reduce((a,x)=>x.pid==pid&&/^(venda consignado|consignado |devolução consignado)/i.test(x.m||'')?a+x.q:a,0);
const saidas=pid=>outs(pid,'venda')+outs(pid,'consignacao');
const disp=p=>p.q+ajSum(p.id)-saidas(p.id);
const lcode=p=>'L'+String(p.id).padStart(4,'0');
const dtl=p=>p.dt||p.cr||'';
const lotTag=pid=>{const p=S.prod.find(x=>x.id==pid);return p?`<br><small>${esc(p.cod)} · ${lcode(p)} · lote de ${fmtD(dtl(p))}</small>`:''};
const dispV=p=>disp(p)-V.it.filter(i=>i.pid==p.id).reduce((a,i)=>a+i.q,0);
const vtot=v=>v.it.reduce((a,i)=>a+i.q*i.p,0);
const vnum=v=>String(v.id).padStart(4,'0');
function trend(atual,anterior){
  if(anterior===0)return atual>0?'<span class="kpi-trend up">↑</span>':'';
  const dif=(atual-anterior)/Math.abs(anterior);
  if(dif>0.05)return '<span class="kpi-trend up">↑</span>';
  if(dif<-0.05)return '<span class="kpi-trend down">↓</span>';
  return '<span class="kpi-trend neutral">→</span>';
}
function vendas(){
  if(!S.vok)return '<div class="card"><h2>Vendas</h2><p>Não consegui preparar as tabelas de vendas no banco. Importe novamente o arquivo <b>database.sql</b> no phpMyAdmin e recarregue a página.</p></div>';
  const lab=V.t=='venda'?'venda':V.t=='pedido'?'pedido':'brinde',ok=S.vendas.find(v=>v.id==okSale);
  const seg=(t,l)=>`<button class="seg ${V.t==t?'on':''}" data-vt="${t}">${l}</button>`;
  const tag=v=>v.st=='finalizado'?'<span class="tag tg-finalizado">Finalizado</span>':v.st=='devolvida'?'<span class="tag tg-devolvida">Devolvida</span>':v.t=='venda'?'<span class="tag tg-venda">Venda</span>':v.t=='pedido'?'<span class="tag tg-pedido">Pedido</span>':'<span class="tag tg-brinde">Brinde</span>';
  return (ok?`<div class="card okb"><span>✔ <b>${ok.t=='venda'?'Venda':ok.t=='pedido'?'Pedido':'Brinde'} nº ${vnum(ok)}</b> registrada e estoque atualizado.</span><button class="b" data-pdf="${ok.id}">Gerar PDF</button></div>`:'')+`
  <div class="card"><h2>Nova movimentação</h2>
  <div class="segs">${seg('venda','Venda')}${seg('pedido','Pedido')}${seg('brinde','Brinde')}</div>
  <div class="fbar"><div class="fq sbar"><label>Cliente (do cadastro)<input data-v="cl" id="vcl" value="${esc(V.cl)}" placeholder="Digite para buscar um cliente cadastrado" autocomplete="off"></label><div id="vrescl" class="sres"></div></div>
  <label>Data da ${lab}<input data-v="dt" type="date" value="${esc(V.dt)}"></label>${V.t==='pedido'?`<label>Data/hora de entrega<input data-v="de" type="datetime-local" value="${esc(V.de||'')}" style="width:100%"></label>`:''}</div>
  ${V.t==='pedido'?'':''}
  <div class="fbar"><div class="fq sbar"><label>Produto / lote (do estoque)<input data-v="pn" id="vpq" value="${esc(V.pn)}" placeholder="Digite o produto ou o código para buscar..." autocomplete="off"></label><div id="vresp" class="sres"></div></div>
  <label>Quantidade<input data-v="q" type="number" min="1" step="1" placeholder="0" value="${esc(V.q)}"></label><button class="b" id="vadd">+ Adicionar item</button></div>
  ${V.it.length?`<div class="wrap"><table class="rt"><tr><th>Produto</th><th>Qtd</th><th>Preço un</th><th>Subtotal</th><th></th></tr>
  ${V.it.map((it,i)=>`<tr><td class="l"><b>${esc(it.n)}</b>${lotTag(it.pid)}</td><td><input type="number" min="1" step="1" data-vi="${i}.q" value="${it.q}"></td><td><input type="number" step="any" data-vi="${i}.p" value="${it.p}"></td><td id="vs${i}">${brl(it.q*it.p)}</td><td><button class="x" data-vdel="${i}" title="Remover" aria-label="Remover item">✕</button></td></tr>`).join('')}</table></div>`:'<p class="hint">Nenhum item adicionado ainda.</p>'}
  <div class="fbar" style="margin-top:10px"><div class="fq"><label>Observações (opcional)<input data-v="obs" value="${esc(V.obs)}"></label></div></div>
  ${V.t==='venda'?`<div class="fbar" style="margin-top:10px"><div class="fq"><label>Forma de pagamento<label class="hint" style="font-weight:400;font-size:11px">apenas vendas</label></label><select data-v="fp"><option value="">Selecione a forma de pagamento</option>${S.fp.filter(x=>x.a).map(x=>`<option value="${esc(x.n)}">${esc(x.n)}</option>`).join('')}</select></div></div>`:''}
  <div class="vtot">Total: <b id="vtot">${brl(vtot(V))}</b></div>
  <button class="b" id="vreg">Registrar ${lab}</button></div>
  <div class="card"><h2>Histórico</h2>
  ${S.vendas.some(v=>v.t!=='consignacao')?`<div class="fbar"><div class="fq"><label>Buscar por cliente ou produto<input id="vfq" type="search" value="${esc(VF.q)}" autocomplete="off"></label></div>
  <label>Tipo<select id="vft"><option value="">Todos</option><option value="venda" ${VF.t=='venda'?'selected':''}>Vendas</option><option value="pedido" ${VF.t=='pedido'?'selected':''}>Pedidos ativos</option><option value="brinde" ${VF.t=='brinde'?'selected':''}>Brindes ativos</option><option value="devolvida" ${VF.t=='devolvida'?'selected':''}>Devolvidas</option></select></label>
  <label>De<input id="vfa" type="date" value="${esc(VF.a)}"></label><label>até<input id="vfb" type="date" value="${esc(VF.b)}"></label></div>
  <p class="hint" id="vsum"></p>
  <div class="wrap"><table class="rt" id="vtab"><tr><th>Data</th><th>Nº</th><th>Situação</th><th>Cliente</th><th>Itens</th><th>Total</th><th>Ações</th></tr>
  ${S.vendas.filter(v=>v.t!=='consignacao').map(v=>`<tr><td>${fmtD(v.dt)}</td><td class="c">#${vnum(v)}</td><td class="c">${tag(v)}</td><td class="l"><b>${esc(v.cl)}</b></td><td class="l" style="white-space:normal;min-width:220px">${v.it.map(i=>i.q+'× '+esc(i.n)).join('; ')}</td><td><b>${brl(vtot(v))}</b></td>
  <td class="c" style="white-space:normal"><button class="sm" data-pdf="${v.id}">PDF</button>${v.t=='pedido'&&v.st=='ativa'?`<button class="sm" data-vop="converter" data-vid="${v.id}">Virou venda</button><button class="sm" data-vop="editar" data-vid="${v.id}">Editar</button>`:''}${v.t=='brinde'&&v.st=='ativa'?`<button class="sm" data-vop="devolver" data-vid="${v.id}">Devolver</button>`:''}<button class="sm" data-vop="excluir" data-vid="${v.id}">Excluir</button></td></tr>`).join('')}</table></div>`:'<p class="hint">Nenhuma venda, pedido ou brinde registrado ainda.</p>'}</div>`;
}
function buscaVC(v){
  const el=document.getElementById('vrescl');if(!el)return;
  const nv=norm(v).trim();
  const L=buscaSugerida(el,v,S.cli,c=>c.n+' '+c.tel+' '+c.em,(c,k)=>`<button class="sit ${k?'':'on'}" data-vpc="${c.id}"><span><b>${esc(c.n)}</b><small>${esc(c.tel)||'sem telefone'}${c.em?' · '+esc(c.em):''}</small></span><span class="r">${S.vendas.filter(x=>x.cid==c.id).length} registro(s)<small>de vendas</small></span></button>`,'');
  const exact=nv&&S.cli.some(c=>norm(c.n).trim()==nv);
  if(nv&&!exact)el.innerHTML+=`<button class="sit ${L.length?'':'on'}" data-vpn="1"><span><b>+ Cadastrar “${esc(v.trim())}” como novo cliente</b><small>Só o nome é obrigatório; complete os dados na aba Clientes</small></span></button>`;
  if(!el.innerHTML)el.innerHTML='<div class="sno" style="color:#555">Nenhum cliente cadastrado ainda. Digite o nome para cadastrar.</div>';
}
function buscaVP(v){
  const el=document.getElementById('vresp');if(!el)return;
  const pool=S.prod.filter(p=>p.n&&dispV(p)>0).sort((a,b)=>dtl(a).localeCompare(dtl(b))||a.id-b.id);
  buscaSugerida(el,v,pool,p=>p.n+' '+p.cod,(p,k)=>`<button class="sit ${k?'':'on'}" data-vpp="${p.id}"><span><b>${esc(p.n)}</b><small>${esc(p.cod)} · ${lcode(p)} · lote de ${fmtD(dtl(p))}</small></span><span class="r">${brl(p.v)}<small>disponível: ${dispV(p)}</small></span></button>`,'Nenhum lote com saldo encontrado');
}
function applyVFilter(){
  const tb=document.getElementById('vtab');if(!tb)return;
  const terms=norm(VF.q).split(/\s+/).filter(Boolean),rows=[...tb.rows].slice(1);let n=0,sv=0,so=0;
  const vis=S.vendas.filter(x=>x.t!=='consignacao');
  rows.forEach((tr,i)=>{const v=vis[i];if(!v)return;
    let ok=terms.every(t=>norm(v.cl+' '+v.it.map(x=>x.n).join(' ')).includes(t));
    if(ok&&VF.t)ok=VF.t=='devolvida'?v.st=='devolvida':(v.t==VF.t&&v.st!='devolvida');
    if(ok&&VF.a)ok=v.dt>=VF.a;if(ok&&VF.b)ok=v.dt<=VF.b;
    tr.style.display=ok?'':'none';
    if(ok){n++;if(v.st!='devolvida'){if(v.t=='venda')sv+=vtot(v);else if(v.t=='pedido'||v.t=='brinde')so+=vtot(v)}}});
  document.getElementById('vsum').textContent=`Mostrando ${n} de ${rows.length} · Vendas: ${brl(sv)} · Pedidos/brindes: ${brl(so)}`;
}
// ---- PDF (gerado no próprio navegador, sem bibliotecas) ----
function pdfVenda(v){
  const cp=x=>String(x).replace(/\u00a0/g,' ').replace(/[—–]/g,'-').replace(/[’‘]/g,"'").replace(/[“”]/g,'"').replace(/[^\x20-\xFF]/g,'?');
  const pe=x=>cp(x).replace(/[\\()]/g,'\\$&');
  const W={' ':278,',':278,'.':278,'-':333,'R':722,'$':556,'x':500};
  const wd=(x,z,b)=>[...cp(x)].reduce((a,c)=>a+(W[c]||(/[0-9]/.test(c)?556:/[A-Z]/.test(c)?(b?740:690):(b?570:520))),0)*z/1000;
  const fit=(x,max,z)=>{x=cp(x);while(wd(x,z)>max&&x.length>1)x=x.slice(0,-1);return x};
  const OR='0.96 0.486 0',pages=[];let c='',y=0;
  const cs=k=>k.trim().split(/\s+/).length==1?k+' g':k+' rg';
  const T=(x,yy,x2,z=10,b=0,col='0',al='l')=>{const w=wd(x2,z,b);if(al=='r')x-=w;if(al=='c')x-=w/2;c+=`${cs(col)} BT /F${b?2:1} ${z} Tf ${x.toFixed(1)} ${yy.toFixed(1)} Td (${pe(x2)}) Tj ET\n`};
  const R=(x,yy,w,h,col)=>{c+=`${cs(col)} ${x} ${yy} ${w} ${h} re f\n`};
  const L=(x1,yy,x2,col='0.8 G')=>{c+=`${col} 0.6 w ${x1} ${yy} m ${x2} ${yy} l S\n`};
  const np=()=>{if(c)pages.push(c);c='';y=792;};
  const cons=v.t==='consignacao',tipoTitulo={venda:'COMPROVANTE DE VENDA',consignacao:'COMPROVANTE DE CONSIGNAÇÃO',pedido:'COMPROVANTE DE PEDIDO',brinde:'COMPROVANTE DE BRINDE'},titulo=tipoTitulo[v.t]||'COMPROVANTE DE VENDA';
  np();R(0,772,595,70,'0.12');R(0,768,595,4,OR);
  T(40,797,'UNIQUE FORMAS',20,1,'1');T(555,799,titulo,11,1,'1','r');T(555,783,'Nº '+vnum(v),10,0,'1','r');
  y=740;T(40,y,'Cliente:',11,1);T(92,y,fit(v.cl,330,11),11);T(555,y,'Data: '+fmtD(v.dt),11,1,'0','r');const cc=S.cli.find(x=>x.id==v.cid);if(cc&&(cc.tel||cc.em||cc.end)){y-=16;T(40,y,fit([cc.tel,cc.em,cc.end].filter(Boolean).join('  ·  '),515,9),9,0,'0.35')}
  y-=18;T(40,y,'Situação:',11,1);T(98,y,v.st=='devolvida'?'Devolvida':v.t=='pedido'?'Pedido aguardando entrega':v.t=='brinde'?'Brinde entregue':cons?'Em consignação (sujeita a acerto ou devolução)':'Venda concluída',11);
  if(v.obs){y-=18;T(40,y,'Obs.:',11,1);T(75,y,fit(v.obs,480,11),11)}
  y-=30;
  const head=()=>{R(40,y-6,515,22,OR);T(48,y,'Produto',10,1,'1');T(390,y,'Qtd',10,1,'1','r');T(470,y,'Preço un.',10,1,'1','r');T(548,y,'Subtotal',10,1,'1','r');y-=26};
  head();
  v.it.forEach((i,k)=>{
    if(y<110){np();head()}
    if(k%2==0)R(40,y-6,515,20,'0.96');
    const lt=S.prod.find(x=>x.id==i.pid);T(48,y,fit(i.n+(lt&&lt.cod?'  ('+lt.cod+' / '+lcode(lt)+')':''),325,10),10);T(390,y,String(i.q),10,0,'0','r');T(470,y,brl(i.p),10,0,'0','r');T(548,y,brl(i.q*i.p),10,0,'0','r');y-=20;
  });
  L(40,y+8,555,'0.5 G');y-=14;T(548,y,'TOTAL: '+brl(vtot(v)),14,1,'0','r');y-=34;
  if(y<170){np()}
  if(cons)T(40,y,'Mercadoria entregue em consignação: o cliente deve acertar o valor das peças vendidas e devolver as demais.',8.5,0,'0.35');
  const sy=Math.min(y-50,200);L(60,sy,260,'0 G');L(335,sy,535,'0 G');
  T(160,sy-13,'Assinatura do cliente',9,0,'0.35','c');T(435,sy-13,'Unique Formas',9,0,'0.35','c');
  pages.push(c);
  const tipoArq={venda:'venda',consignacao:'consignacao',pedido:'pedido',brinde:'brinde'},tArq=tipoArq[v.t]||'venda';
  pdfDoc(pages,(tArq)+'_'+vnum(v)+'_'+(norm(v.cl).replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'')||'cliente')+'.pdf',pe);
}
// Builder de PDF compartilhado (paginas 595x842 + rodape numerado + download)
function pdfDoc(pages,nomeArq,pe){
  const pg=pages.map((p,k)=>p+`0.5 g BT /F1 8 Tf 40 24 Td (${pe('Documento gerado pelo sistema Custos Unique Formas · página '+(k+1)+'/'+pages.length)}) Tj ET\n`);
  let out='%PDF-1.4\n',off=[];
  const put=(n,body)=>{off[n]=out.length;out+=n+' 0 obj\n'+body+'\nendobj\n'};
  put(1,'<< /Type /Catalog /Pages 2 0 R >>');
  put(2,`<< /Type /Pages /Kids [${pg.map((_,k)=>(5+2*k)+' 0 R').join(' ')}] /Count ${pg.length} >>`);
  put(3,'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
  put(4,'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
  pg.forEach((p,k)=>{put(5+2*k,`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ${6+2*k} 0 R >>`);put(6+2*k,`<< /Length ${p.length} >>\nstream\n${p}endstream`)});
  const n=4+2*pg.length,xr=out.length;
  out+=`xref\n0 ${n+1}\n0000000000 65535 f \n`+Array.from({length:n},(_,i)=>String(off[i+1]).padStart(10,'0')+' 00000 n \n').join('')+`trailer\n<< /Size ${n+1} /Root 1 0 R >>\nstartxref\n${xr}\n%%EOF`;
  const bytes=new Uint8Array(out.length);for(let i=0;i<out.length;i++)bytes[i]=out.charCodeAt(i)&255;
  const a=document.createElement('a');a.href=URL.createObjectURL(new Blob([bytes],{type:'application/pdf'}));
  a.download=nomeArq;
  document.body.appendChild(a);a.click();a.remove();
}
function pdfConsignado(c){
  const cp=x=>String(x).replace(/ /g,' ').replace(/[—–]/g,'-').replace(/[’‘]/g,"'").replace(/[“”]/g,'"').replace(/[^\x20-\xFF]/g,'?');
  const pe=x=>cp(x).replace(/[\\()]/g,'\\$&');
  const W={' ':278,',':278,'.':278,'-':333,'R':722,'$':556,'x':500};
  const wd=(x,z,b)=>[...cp(x)].reduce((a,c)=>a+(W[c]||(/[0-9]/.test(c)?556:/[A-Z]/.test(c)?(b?740:690):(b?570:520))),0)*z/1000;
  const fit=(x,max,z)=>{x=cp(x);while(wd(x,z)>max&&x.length>1)x=x.slice(0,-1);return x};
  const OR='0.96 0.486 0',pages=[];let c2='',y=0;
  const cs=k=>k.trim().split(/\s+/).length==1?k+' g':k+' rg';
  const T=(x,yy,x2,z=10,b=0,col='0',al='l')=>{const w=wd(x2,z,b);if(al=='r')x-=w;if(al=='c')x-=w/2;c2+=`${cs(col)} BT /F${b?2:1} ${z} Tf ${x.toFixed(1)} ${yy.toFixed(1)} Td (${pe(x2)}) Tj ET\n`};
  const R=(x,yy,w,h,col)=>{c2+=`${cs(col)} ${x} ${yy} ${w} ${h} re f\n`};
  const L=(x1,yy,x2,col='0.8 G')=>{c2+=`${col} 0.6 w ${x1} ${yy} m ${x2} ${yy} l S\n`};
  const np=()=>{if(c2)pages.push(c2);c2='';y=792;};
  np();R(0,772,595,70,'0.12');R(0,768,595,4,OR);
  T(40,797,'UNIQUE FORMAS',20,1,'1');T(555,799,'COMPROVANTE DE CONSIGNADO',11,1,'1','r');T(555,783,'Nº '+c.numero,10,0,'1','r');
  y=740;T(40,y,'Cliente:',11,1);T(92,y,fit(c.cliente_nome||'-',330,11),11);T(555,y,'Data: '+fmtD(c.data_criacao),11,1,'0','r');
  y-=18;T(40,y,'Status:',11,1);T(98,y,c.status||'ativo',11);
  y-=18;T(40,y,'Valor total:',11,1);T(92,y,brl(c.valor_total||0),11);
  y-=18;T(40,y,'Valor vendido:',11,1);T(92,y,brl(c.valor_vendido||0),11);
  y-=18;T(40,y,'Pendente:',11,1);T(92,y,brl((c.valor_total||0)-(c.valor_vendido||0)),11);
  y-=30;
  const head=()=>{R(40,y-6,515,22,OR);T(48,y,'Produto',10,1,'1');T(360,y,'Entregue',10,1,'1','r');T(410,y,'Vendido',10,1,'1','r');T(460,y,'Restante',10,1,'1','r');T(510,y,'Subtotal',10,1,'1','r');y-=26};
  head();
  (c.itens||[]).forEach((i,k)=>{
    if(y<110){np();head()}
    if(k%2==0)R(40,y-6,515,20,'0.96');
    T(48,y,fit(i.produto_nome||i.n||'',300,10),10);T(360,y,String(i.qtd_entregue||0),10,0,'0','r');T(410,y,String(i.qtd_vendida||0),10,0,'0','r');T(460,y,String((i.qtd_entregue||0)-(i.qtd_vendida||0)),10,0,'0','r');T(510,y,brl(i.subtotal||0),10,0,'0','r');y-=20;
  });
  L(40,y+8,555,'0.5 G');y-=14;T(548,y,'TOTAL VENDIDO: '+brl(c.valor_vendido||0),14,1,'0','r');y-=34;
  if(y<170){np()}
  T(40,y,'Link do cliente:',11,1);T(98,y,'consignado_cliente.php?token='+(c.token||''),10,0,'0');
  pages.push(c2);
  const clienteSlug=norm(c.cliente_nome||'cliente').replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'');
  pdfDoc(pages,'consignado_'+c.numero+'_'+clienteSlug+'.pdf',pe);
}
const fmtD=d=>d?d.split('-').reverse().join('/'):'';
// Helper unico de sugestoes (.sres): termo -> filtra itens por textoDe -> renderItem
function buscaSugerida(el,v,itens,textoDe,renderItem,msgVazio){
  if(!el)return [];
  const terms=norm(v).split(/\s+/).filter(Boolean);
  if(!terms.length){el.innerHTML='';return []}
  const L=itens.filter(it=>terms.every(t=>norm(textoDe(it)).includes(t))).slice(0,8);
  el.innerHTML=L.length?L.map((it,k)=>renderItem(it,k)).join(''):('<div class="sno">'+msgVazio+'</div>');
  return L;
}
function buscaSim(v){
  const el=document.getElementById('sres');if(!el)return;
  buscaSugerida(el,v,S.prod.map((p,i)=>({p,i})),({p})=>p.n+' '+p.cod,({p,i},k)=>{const c=calc(p);
    return `<button class="sit ${k?'':'on'}" data-pick="${i}"><span><b>${esc(p.n)||'(sem nome)'}</b><small>${esc(p.cod)}${p.dt?' · '+fmtD(p.dt):''}</small></span><span class="r">${brl(p.v)}<small>lucro ${brl(c.lu)} · ${pc(c.mg)}</small></span></button>`},'Nenhum produto encontrado');
}
function simulador(){
  if(!S.prod.length)return '<div class="card">Cadastre um produto primeiro.</div>';
  if(S.sel>=S.prod.length)S.sel=0;
  const p=S.prod[S.sel],c=calc(p),pr=+S.sp>0?+S.sp:p.v,tx=pr*S.cfg.tx/100;
  const lu=pr-c.un-tx,mg=pr>0?lu/pr:0,lb=lu*p.q,lh=p.h>0?lb/p.h:0;
  const nb=p.q>0?Math.ceil(S.sq/p.q):0,custo=nb*c.tot,rec=S.sq*pr,lucro=rec-custo-rec*S.cfg.tx/100;
  const parts=[['Filamento',c.fil,'#f57c00'],['Energia',c.en,'#424242'],['Depreciação + perda',c.dep,'#ffb74d'],['Outros',c.out,'#9e9e9e']];
  let a=0;const grad=c.tot>0?parts.map(([,v,col])=>{const s=a;a+=v/c.tot*100;return `${col} ${s}% ${a}%`}).join(','):'#ddd 0 100%';
  const R=(l,v,hi)=>`<div class="row ${hi?'hi':''}"><span>${l}</span><span>${v}</span></div>`;
  return `<div class="card"><h2>Simulador</h2>
  <div class="sbar"><label>Buscar por produto ou código<input id="sbusca" type="search" placeholder="Comece a digitar o produto ou o código..." autocomplete="off"></label><div id="sres" class="sres"></div></div>
  <div class="row" style="border:0"><span><b>Produto</b></span>
  <select data-p="sel" data-t="i" style="max-width:320px">${S.prod.map((x,i)=>`<option value="${i}" ${i==S.sel?'selected':''}>${esc(x.n)||'(sem nome)'} (${esc(x.cod)})</option>`).join('')}</select></div></div>
  <div class="grid">
  <div class="card"><h2>Custo da bandeja</h2>
  ${R('Filamento ('+esc(p.f)+', '+num(p.g)+' g)',brl(c.fil))}${R('Energia ('+num(p.h)+' h)',brl(c.en))}${R('Depreciação + perda',brl(c.dep))}${R('Outros custos',brl(c.out))}
  ${R('Custo total da bandeja',brl(c.tot),1)}${R('Custo por unidade ('+p.q+' un)',brl(c.un),1)}
  <div class="pie" style="background:conic-gradient(${grad})"></div>
  <div class="leg">${parts.map(([n,v,col])=>`<span><i style="background:${col}"></i>${n} ${c.tot>0?pc(v/c.tot):'-'}</span>`).join('')}</div></div>
  <div class="card"><h2>Preço e lucro</h2>
  ${R('Preço cadastrado',brl(p.v))}
  <div class="row"><span>Preço para simular<br><span class="hint">vazio = usa o cadastrado</span></span>${inp('sp',S.sp,'s','placeholder="ex.: 4,50"')}</div>
  ${R('Preço aplicado',brl(pr))}${R('Taxa de venda',brl(tx))}${R('Lucro por unidade',brl(lu),1)}${R('Margem',pc(mg),1)}
  ${R('Lucro por bandeja',brl(lb))}${R('Lucro por hora de máquina',brl(lh))}${R('Preço sugerido ('+num(S.cfg.ma,0)+'% de margem)',brl(c.sug))}</div>
  <div class="card"><h2>Orçamento de pedido</h2>
  <div class="row"><span>Quantidade pedida (un)</span>${inp('sq',S.sq||'','n','placeholder="0" min="0"')}</div>
  ${R('Bandejas necessárias',nb)}${R('Unidades produzidas',nb*p.q)}${R('Tempo total de impressão',num(nb*p.h)+' h')}
  ${R('Custo da produção',brl(custo))}${R('Receita do pedido',brl(rec))}${R('Lucro estimado',brl(lucro),1)}
  <p class="hint">O custo conta todas as bandejas impressas (pode sobrar peça); a receita conta só a quantidade pedida.</p></div></div>`;
}

function config(){
  const C=S.cfg,r=(l,k,h)=>`<div class="row"><span>${l}<br><span class="hint">${h}</span></span>${inp('cfg.'+k,C[k])}</div>`;
  return `<div class="grid"><div class="card"><h2>Custos da máquina</h2>
  ${r('Energia mensal (R$)','em','Dividido por 30 preenche a energia por dia abaixo')}${r('Energia por dia, 24h (R$)','ed','Valor da planilha original: R$ 7,00')}<div class="row"><span>Energia por hora</span><span>${brl(C.ed/24)}</span></div>
  ${r('Depreciação + perda por dia (R$)','dd','Valor da planilha original: R$ 15,00')}<div class="row"><span>Depreciação + perda por hora</span><span>${brl(C.dd/24)}</span></div>
  <h2 style="margin-top:18px">Preço e metas</h2>
  ${r('Taxa de venda / marketplace (%)','tx','Preencha se a plataforma cobra comissão')}
  ${r('Margem desejada (%)','ma','Usada no preço sugerido')}
  ${r('Margem mínima (%)','mm','Abaixo disso o status vira ATENÇÃO')}</div>
  <div class="card"><h2>Filamentos</h2><p><button class="b" id="openfil">Gerenciar filamentos</button></p>
  <h2 style="margin-top:18px">Backup dos dados</h2>
  <p class="hint">Os dados ficam no banco de dados do servidor. Exporte um arquivo de vez em quando para guardar uma cópia extra. Importar substitui tudo pelo conteúdo do backup.</p>
  <button class="g" id="exp">Exportar backup</button> <button class="g" id="imp">Importar backup</button>
  <input type="file" id="file" accept=".json" style="display:none"></div>
  <div class="card"><h2>Formas de pagamento</h2>
  <p class="hint">Cadastre as formas de pagamento usadas nas vendas (ex.: Dinheiro, Pix, Cartão, Boleto). Elas aparecem para seleção ao registrar uma venda.</p>
  <div class="fbar"><div class="fq"><label>Nova forma de pagamento<input id="fpn" type="text" placeholder="Ex.: Dinheiro" maxlength="60" autocomplete="off"></label></div>
  <button class="b" id="fpsave">Salvar forma</button></div>
  <p class="hint" id="fpsum"></p><div id="fpwrap"></div></div></div>`;
}
function renderFp(){const w=document.getElementById('fpwrap');if(!w)return;const L=S.fp.filter(x=>x.a);document.getElementById('fpsum').textContent=`${L.length} forma(s) ativa(s) · ${S.fp.length-L.length} inativa(s)`;w.innerHTML=L.length?`<div class="wrap"><table class="rt"><tr><th>Forma de pagamento</th><th></th></tr>${L.map(x=>`<tr><td class="l">${esc(x.n)}</td><td class="c"><button class="x" data-fpdel="${x.id}" aria-label="Excluir forma de pagamento">✕</button></td></tr>`).join('')}</table></div>`:'<p class="hint">Nenhuma forma de pagamento cadastrada.</p>';labelRT()}

function estRows(){
  const terms=norm(E.q).split(/\s+/).filter(Boolean);
  return S.prod.filter(p=>p.n).map(p=>{const cn=consNovo(p.id),ax=ajustesExclCons(p.id);return {p,c:calc(p),aj:ajSum(p.id)-ax,v:outs(p.id,'venda')+cn.v,k:outs(p.id,'consignacao')+cn.r,pd:outs(p.id,'pedido'),br:outs(p.id,'brinde'),d:disp(p),dt:dtl(p)};})
   .filter(r=>terms.every(t=>norm(r.p.cod+' '+r.p.n).includes(t))&&(E.st=='saldo'?r.d>0:E.st=='zero'?r.d<=0:true)&&(!E.a||r.dt>=E.a)&&(!E.b||r.dt<=E.b))
   .sort((x,y)=>x.p.cod.localeCompare(y.p.cod)||x.dt.localeCompare(y.dt)||x.p.id-y.p.id);
}
const sgn=n=>(n>0?'+':'')+n,cor=n=>n<0?'#b71c1c':n>0?'#1b5e20':'inherit';
function estTable(){
  const L=estRows(),pos=r=>Math.max(r.d,0),T={d:0,c:0,v:0};
  L.forEach(r=>{T.d+=r.d;T.c+=pos(r)*r.c.un;T.v+=pos(r)*r.p.v});
  const sm=document.getElementById('esum');
  if(sm)sm.textContent=`${L.length} lote(s) · Disponível: ${T.d} un · Custo em estoque: ${brl(T.c)} · Valor de venda: ${brl(T.v)}`;
  if(!L.length)return '<p class="hint">Nenhum lote encontrado.</p>';
  if(E.mode=='lotes')return `<div class="wrap"><table class="rt"><tr><th>Código</th><th>Produto</th><th>Lote</th><th>Lançado em</th><th>Produzido</th><th>Ajustes</th><th>Vendido</th><th>Consignado</th><th>Pedidos</th><th>Brindes</th><th>Disponível</th><th>Custo/un</th><th>Preço/un</th><th></th></tr>
  ${L.map(r=>`<tr><td class="c"><b>${esc(r.p.cod)}</b></td><td class="l"><b class="pn" title="${esc(r.p.n)}">${esc(r.p.n)}</b></td><td class="c">${lcode(r.p)}</td><td class="c">${fmtD(r.dt)}</td><td>${r.p.q}</td><td style="color:${cor(r.aj)}">${r.aj?sgn(r.aj):'-'}</td><td>${r.v}</td><td>${r.k}</td><td>${r.pd}</td><td>${r.br}</td><td><b style="color:${r.d<=0?'#b71c1c':'inherit'}">${r.d}</b></td><td>${brl(r.c.un)}</td><td>${brl(r.p.v)}</td><td class="c"><button class="sm" data-eaj="${r.p.id}">Ajustar estoque</button></td></tr>`).join('')}</table></div>`;
  const G=new Map();
  L.forEach(r=>{const g=G.get(r.p.cod)||{cod:r.p.cod,n:r.p.n,l:0,q:0,aj:0,v:0,k:0,pd:0,br:0,d:0,c:0,vv:0,ini:r.dt};
    g.l++;g.q+=r.p.q;g.aj+=r.aj;g.v+=r.v;g.k+=r.k;g.pd+=r.pd;g.br+=r.br;g.d+=r.d;g.c+=pos(r)*r.c.un;g.vv+=pos(r)*r.p.v;if(r.dt<g.ini)g.ini=r.dt;G.set(r.p.cod,g)});
  return `<div class="wrap"><table class="rt"><tr><th>Código</th><th>Produto</th><th>Lotes</th><th>1º lote</th><th>Produzido</th><th>Ajustes</th><th>Vendido</th><th>Consignado</th><th>Pedidos</th><th>Brindes</th><th>Disponível</th><th>Custo em estoque</th><th>Valor de venda</th></tr>
  ${[...G.values()].map(g=>`<tr><td class="c"><b>${esc(g.cod)}</b></td><td class="l"><b class="pn" title="${esc(g.n)}">${esc(g.n)}</b></td><td class="c">${g.l}</td><td class="c">${fmtD(g.ini)}</td><td>${g.q}</td><td style="color:${cor(g.aj)}">${g.aj?sgn(g.aj):'-'}</td><td>${g.v}</td><td>${g.k}</td><td>${g.pd}</td><td>${g.br}</td><td><b style="color:${g.d<=0?'#b71c1c':'inherit'}">${g.d}</b></td><td>${brl(g.c)}</td><td>${brl(g.vv)}</td></tr>`).join('')}</table></div>`;
}
function estHist(){
  const terms=norm(E.q).split(/\s+/).filter(Boolean);
  const L=S.aj.map(a=>({a,p:S.prod.find(x=>x.id==a.pid)})).filter(({a,p})=>p&&terms.every(t=>norm(p.cod+' '+p.n+' '+a.m).includes(t)));
  if(!L.length)return '<p class="hint">Nenhum ajuste registrado.</p>';
  return `<div class="wrap"><table class="rt"><tr><th>Data</th><th>Código</th><th>Produto</th><th>Lote</th><th>Quantidade</th><th>Motivo</th></tr>
  ${L.slice(0,200).map(({a,p})=>`<tr><td>${fmtD(a.dt)}</td><td class="c">${esc(p.cod)}</td><td class="l">${esc(p.n)}</td><td class="c">${lcode(p)}</td><td><b style="color:${cor(a.q)}">${sgn(a.q)}</b></td><td class="l" style="white-space:normal;min-width:220px">${esc(a.m)}</td></tr>`).join('')}</table></div>`;
}
function openDel(i){
  const p=S.prod[i];if(!p)return;
  const nv=S.vendas.reduce((a,v)=>a+v.it.filter(x=>x.pid==p.id).length,0),na=S.aj.filter(a=>a.pid==p.id).length,m=document.getElementById('modal');
  m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true"><h2 style="border-color:#c62828">Excluir lote</h2>
  <p><b>${esc(p.n)||'(sem nome)'}</b> · ${esc(p.cod)} · ${lcode(p)}<br><small>Lançado em ${fmtD(dtl(p))} · produzido: ${p.q} · disponível: ${disp(p)}</small></p>
  ${(nv||na)?`<p style="background:#fff3e0;border-left:4px solid #f57c00;padding:8px 10px;font-size:13px">⚠ Este lote tem ${nv} item(ns) em vendas/consignações e ${na} ajuste(s) de estoque. As vendas continuam no histórico, mas o saldo deste lote deixa de existir.</p>`:''}
  <label style="display:block;font-size:12px;color:#555">Motivo da exclusão (obrigatório)<textarea id="dmot" rows="3" maxlength="255" placeholder="Ex.: cadastro duplicado, lançado por engano..." style="width:100%;font:inherit;font-size:14px;margin-top:4px;padding:6px;border:1px solid #bbb;border-radius:4px"></textarea></label>
  <p id="derr" style="color:#b71c1c;font-size:13px;min-height:18px;margin:6px 0"></p>
  <div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap"><button class="g" id="dcancel">Cancelar</button><button class="del" style="padding:10px 18px;font-size:14px" id="dok">Excluir definitivamente</button></div></div>`;
  m.style.display='flex';DEL=p.id;document.getElementById('dmot').focus();
}
function closeDel(){const m=document.getElementById('modal');m.style.display='none';m.innerHTML='';DEL=0}
// ---- Modal: gerenciar filamentos (máx 10 por tela) ----
let FIL={page:0,q:''};
const FIL_PAGE=10;
function openFilModal(){
  const m=document.getElementById('modal');
  const fil=S.fil.filter(x=>!FIL.q||norm(x.n+' '+(x.cn||'')+' '+(x.c||'')).includes(norm(FIL.q)));
  const start=FIL.page*FIL_PAGE;
  const slice=fil.slice(start,start+FIL_PAGE);
  const cards=slice.map((x,i)=>{
    const idx=S.fil.findIndex(f=>f.n===x.n&&f.p===x.p&&f.c===x.c&&f.cn===x.cn);
    return `<div class="fil-card" style="display:flex;align-items:center;gap:8px;padding:6px 10px;border:1px solid var(--border);border-radius:6px;margin-bottom:6px;background:var(--card-bg)">
      <input data-p="fil.${idx}.n" data-t="s" value="${esc(x.n||'')}" style="flex:1;font-size:12px;padding:4px 6px;border:1px solid var(--border);border-radius:4px;background:var(--input-bg);color:var(--text)">
      <input data-p="fil.${idx}.p" value="${x.p||0}" style="width:70px;font-size:12px;padding:4px 6px;border:1px solid var(--border);border-radius:4px;background:var(--input-bg);color:var(--text)">
      <input type="color" data-p="fil.${idx}.c" value="${x.c||'#f57c00'}" style="width:28px;height:24px;border:none;cursor:pointer">
      <input data-p="fil.${idx}.cn" data-t="s" value="${esc(x.cn||'')}" style="flex:1;font-size:12px;padding:4px 6px;border:1px solid var(--border);border-radius:4px;background:var(--input-bg);color:var(--text)">
      <button class="x" data-delfil="${idx}" aria-label="Excluir filamento" style="padding:2px 6px;font-size:13px">✕</button>
    </div>`;
  }).join('');
  const prev=FIL.page>0;
  const next=start+FIL_PAGE<fil.length;
  m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true" style="max-width:760px;width:95vw;max-height:82vh;overflow:visible;padding:12px">
    <div style="display:flex;align-items:center;gap:8px;margin-bottom:10px;flex-wrap:wrap">
      <h2 style="border-color:#f57c00;margin:0;font-size:15px;flex-shrink:0">Filamentos</h2>
      <label style="font-size:12px;color:var(--muted);margin:0;flex-shrink:0">Buscar</label>
      <input id="filq" type="search" placeholder="nome ou cor" value="${esc(FIL.q)}" style="flex:1;min-width:120px;font-size:12px;padding:4px 6px;border:1px solid var(--border);border-radius:4px;background:var(--input-bg);color:var(--text)">
    </div>
    <div style="border:1px solid var(--border);border-radius:4px">${cards||`<div style="padding:20px;text-align:center;color:#666">Nenhum filamento encontrado.</div>`}</div>
    <p style="margin:10px 0 4px;font-size:12px;color:var(--muted)">${fil.length} filamento(s) · exibindo ${start+1}-${Math.min(start+slice.length,fil.length)} de ${fil.length}</p>
    <div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;margin-top:10px">
      <button class="g" id="filprev" ${!prev?'disabled':''} style="padding:7px 16px;font-size:13px">Anterior</button>
      <button class="g" id="filnext" ${!next?'disabled':''} style="padding:7px 16px;font-size:13px">Próximo</button>
      <button class="b" id="filadd" style="padding:7px 18px;font-size:13px;margin-left:auto">+ Novo filamento</button>
      <button class="b" id="filsave" style="padding:7px 18px;font-size:13px;background:#2e7d32">Salvar alterações</button>
      <button class="g" id="filclose" style="padding:7px 18px;font-size:13px">Fechar</button>
    </div>
  </div>`;
  m.style.display='flex';
  document.getElementById('filclose').onclick=()=>{closeFilModal();render();};
  document.getElementById('filsave').onclick=async()=>{await persist('fil');notify('Filamentos salvos.','sucesso');};
  document.getElementById('filq').oninput=function(){FIL.q=this.value;FIL.page=0;openFilModal();};
  document.getElementById('filprev').onclick=()=>{if(FIL.page>0){FIL.page--;openFilModal();}};
  document.getElementById('filnext').onclick=()=>{if(start+FIL_PAGE<fil.length){FIL.page++;openFilModal();}};
  document.getElementById('filadd').onclick=()=>{S.fil.push({n:'',p:0});FIL.page=Math.ceil(fil.length/FIL_PAGE)-1;if(FIL.page<0)FIL.page=0;openFilModal();persist('fil');setTimeout(()=>{const inp=document.querySelector(`[data-p="fil.${S.fil.length-1}.n"]`);if(inp){inp.focus();inp.select();}},100);};
  m.querySelectorAll('[data-delfil]').forEach(b=>{
    b.onclick=function(){const idx=+this.dataset.delfil;if(confirm(`Excluir o filamento "${S.fil[idx].n||'(sem nome)'}"?`)){S.fil.splice(idx,1);if(FIL.page*FIL_PAGE>=S.fil.length&&FIL.page>0)FIL.page--;openFilModal();persist('fil');}};
  });
  const onEsc=(e)=>{if(e.key=='Escape'){closeFilModal();render();document.removeEventListener('keydown',onEsc);}};
  document.addEventListener('keydown',onEsc);
  const fq=document.getElementById('filq');
  if(fq){fq.value=FIL.q;fq.focus();try{fq.setSelectionRange(FIL.q.length,FIL.q.length)}catch(e){}}
}
function closeFilModal(){const m=document.getElementById('modal');m.style.display='none';m.innerHTML='';FIL={page:0,q:''};}
// ---- Modal: converter consignacao em venda (parcial) ----
let CONV={vid:0,itens:[]};
function vnumStr(id){return String(id).padStart(4,'0')}
function openConvModal(vid){
  const v=S.vendas.find(x=>x.id==vid);if(!v||!(v.t==='consignacao'||v.t==='pedido')||v.st!=='ativa')return;
  CONV.vid=vid;CONV.itens=v.it.map(i=>({id:i.id,pid:i.pid,n:i.n,q:i.q,sel:false,qtd:i.q,p:i.p||0}));
  const m=document.getElementById('modal');
  let rows=CONV.itens.map((it,k)=>`<tr style="font-size:12px"><td class="c" style="padding:2px 4px;width:70px"><label style="display:flex;align-items:center;justify-content:center;gap:4px;margin:0"><input type="checkbox" data-cs="${k}" style="width:14px;height:14px"></label></td><td style="padding:2px 4px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;text-align:left"><span title="${esc(it.n)}">${esc(it.n)}</span><span style="color:#777;font-size:11px"> ${it.q}×</span></td><td class="c" style="padding:2px 4px;width:120px"><input type="number" min="1" step="1" data-cq="${k}" value="${it.qtd}" disabled style="width:70px;font-size:12px;padding:1px 3px"></td></tr>`).join('');
  const fpAtivas=S.fp.filter(x=>x.a);
  const tipoLabel=v.t==='pedido'?'pedido':'consignação';
  const fpHtml=fpAtivas.length?`<div class="fbar" style="margin-top:8px"><div class="fq"><label>Forma de pagamento <span style="color:#b71c1c">*</span><label class="hint" style="font-weight:400;font-size:11px">apenas vendas</label></label><select id="convfp"><option value="">Selecione a forma de pagamento</option>${fpAtivas.map(x=>`<option value="${esc(x.n)}">${esc(x.n)}</option>`).join('')}</select></div></div>`:'<p class="hint" style="margin-top:8px">Cadastre formas de pagamento em Configurações antes de converter.</p>';
  m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true" style="max-width:820px;width:96vw;max-height:none;overflow:visible;padding:10px"><h2 style="border-color:#f57c00;margin:0 0 6px 0;font-size:15px">Converter itens do ${tipoLabel} #${vnumStr(vid)} em venda</h2>
  <p style="font-size:12px;color:#555;margin:0 0 8px 0">Marque os itens e ajuste a quantidade. Somente os selecionados serão transformados em venda.</p>
  <table style="width:100%;border-collapse:collapse;font-size:12px"><thead><tr style="border-bottom:2px solid #f57c00"><th style="text-align:center;padding:4px 4px;font-size:12px;width:70px">Selecionar</th><th style="text-align:left;padding:4px 4px;font-size:12px">Produto</th><th style="text-align:center;padding:4px 4px;font-size:12px;width:120px">Qtd a converter</th></tr></thead><tbody>${rows}</tbody></table>${fpHtml}
  <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:10px"><button class="g" id="ccancel" style="padding:6px 14px;font-size:13px">Cancelar</button><button class="b" id="csave" disabled style="padding:6px 16px;font-size:13px">Converter selecionados</button></div></div>`;
  m.style.display='flex';
  m.querySelectorAll('[data-cs]').forEach(cb=>{cb.onchange=function(){const k=+this.dataset.cs;const qi=m.querySelector('[data-cq="'+k+'"]');qi.disabled=!this.checked;CONV.itens[k].sel=this.checked;updConvBtn();}});
  m.querySelectorAll('[data-cq]').forEach(inp=>{inp.oninput=function(){const k=+this.dataset.cq;const v=Math.max(1,Math.floor(+this.value||0));CONV.itens[k].qtd=v;this.value=v;updConvBtn();}});
  document.getElementById('ccancel').onclick=()=>{closeConv();render();};
  document.getElementById('csave').onclick=async()=>{
    const sel=CONV.itens.filter(x=>x.sel).map(x=>({id:x.id,q:x.qtd}));
    if(!sel.length){notify('Selecione ao menos um item.');return;}
    const fp=document.getElementById('convfp');
    if(fp&&!fp.value){notify('Informe a forma de pagamento.');return;}
    try{await api('venda_op',{id:vid,op:'converter_parcial',itens:sel,forma_pagamento:fp?fp.value:''});closeConv();okSale=0;await carregar();notify('Itens convertidos em venda com estoque atualizado.','sucesso')}catch(x){if(x.message!='login')notify(x.message)}
  };
}
function updConvBtn(){const b=document.getElementById('csave');if(b)b.disabled=!CONV.itens.some(x=>x.sel);}
function updRetBtn(){const b=document.getElementById('rsave');if(b)b.disabled=!RET.itens.some(x=>x.sel);}
function closeConv(){const m=document.getElementById('modal');m.style.display='none';m.innerHTML='';CONV={vid:0,itens:[]};}
document.addEventListener('keydown',e=>{if(e.key=='Escape'&&CONV.vid){closeConv();render();return}});
// ---- Modal: devolver consignacao (parcial) ----
let RET={vid:0,itens:[]};
function openRetModal(vid){
  const v=S.vendas.find(x=>x.id==vid);if(!v||!(v.t==='consignacao'||v.t==='pedido'||v.t==='brinde')||v.st!=='ativa')return;
  RET.vid=vid;RET.itens=v.it.map(i=>({id:i.id,pid:i.pid,n:i.n,q:i.q,qtd:i.q,p:i.p||0,sel:false}));
  const m=document.getElementById('modal');
  let rows=RET.itens.map((it,k)=>`<tr style="font-size:12px"><td class="c" style="padding:2px 4px;width:70px"><label style="display:flex;align-items:center;justify-content:center;gap:4px;margin:0"><input type="checkbox" data-rs="${k}" style="width:14px;height:14px"></label></td><td style="padding:2px 4px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;text-align:left"><span title="${esc(it.n)}">${esc(it.n)}</span><span style="color:#777;font-size:11px"> ${it.q}×</span></td><td class="c" style="padding:2px 4px;width:110px"><input type="number" min="1" step="1" data-rq="${k}" value="${it.qtd}" max="${it.q}" style="width:70px;font-size:12px;padding:1px 3px"></td></tr>`).join('');
  const tipoLabel=v.t==='pedido'?'pedido':v.t==='brinde'?'brinde':'consignação';
  const tipoVerb=v.t==='pedido'?'devolver ao estoque (cancelar pedido)':v.t==='brinde'?'devolver ao estoque':'devolver ao estoque';
  m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true" style="max-width:820px;width:96vw;max-height:none;overflow:visible;padding:10px"><h2 style="border-color:#f57c00;margin:0 0 6px 0;font-size:15px">Devolver itens do ${tipoLabel} #${vnumStr(vid)} ${tipoVerb}</h2>
  <p style="font-size:12px;color:#555;margin:0 0 8px 0">Marque os itens e ajuste a quantidade. Somente os selecionados serão devolvidos ao estoque.</p>
  <table style="width:100%;border-collapse:collapse;font-size:12px"><thead><tr style="border-bottom:2px solid #f57c00"><th style="text-align:center;padding:4px 4px;font-size:12px;width:70px">Selecionar</th><th style="text-align:left;padding:4px 4px;font-size:12px">Produto</th><th style="text-align:center;padding:4px 4px;font-size:12px;width:110px">Qtd a devolver</th></tr></thead><tbody>${rows}</tbody></table>
  <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:10px"><button class="g" id="rcancel" style="padding:6px 14px;font-size:13px">Cancelar</button><button class="b" id="rsave" disabled style="padding:6px 16px;font-size:13px">Devolver selecionados</button></div></div>`;
  m.style.display='flex';
  m.querySelectorAll('[data-rs]').forEach(cb=>{cb.onchange=function(){const k=+this.dataset.cs||+this.dataset.rs;const qi=m.querySelector('[data-rq="'+k+'"]');qi.disabled=!this.checked;RET.itens[k].sel=this.checked;updRetBtn();}});
  m.querySelectorAll('[data-rq]').forEach(inp=>{inp.oninput=function(){const v=Math.max(1,Math.floor(+this.value||0));const max=+this.max;if(v>max){this.value=max;notify('Quantidade máxima é '+max);}RET.itens[+this.dataset.rq].qtd=+this.value;}});
  document.getElementById('rcancel').onclick=()=>{closeRet();render();};
  document.getElementById('rsave').onclick=async()=>{
    const sel=RET.itens.filter(x=>x.sel).map(x=>({id:x.id,q:x.qtd}));
    if(!sel.length){notify('Selecione ao menos um item.');return;}
    try{await api('venda_op',{id:vid,op:'devolver_parcial',itens:sel});closeRet();okSale=0;await carregar();notify('Itens devolvidos ao estoque.','sucesso')}catch(x){if(x.message!='login')notify(x.message)}
  };
}
function closeRet(){const m=document.getElementById('modal');m.style.display='none';m.innerHTML='';RET={vid:0,itens:[]};}
document.addEventListener('keydown',e=>{if(e.key=='Escape'&&RET.vid){closeRet();render();return}});
// ---- Editar pedido ----
function editarPedido(vid){
  const v=S.vendas.find(x=>x.id==vid);if(!v||v.t!=='pedido'||v.st!=='ativa')return;
  V={t:'pedido',id:v.id,cid:v.cid||0,cl:v.cl,dt:v.dt,obs:v.obs||'',de:v.de||'',it:v.it.map(i=>({pid:i.pid,n:i.n,q:i.q,p:i.p,kit:i.kit||false})),pid:'',pn:'',q:''};
  render();
  document.querySelector('[data-vt="pedido"]').click();
}
// ---- Modal: excluir venda/consignacao com motivo ----
let SELV={vid:0};
function openDelSaleModal(vid){
  const v=S.vendas.find(x=>x.id==vid);if(!v)return;
  SELV.vid=vid;const m=document.getElementById('modal');
  m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true" style="max-width:640px;width:92vw;max-height:none;overflow:visible;padding:14px"><h2 style="border-color:#c62828;margin:0 0 8px 0;font-size:15px">Excluir ${v.t=='consignacao'?'consignação':v.t=='pedido'?'pedido':v.t=='brinde'?'brinde':'venda'} #${vnumStr(vid)}</h2>
  <p style="font-size:13px;margin:0 0 10px 0"><b>${esc(v.cl)}</b> · ${fmtD(v.dt)} · ${v.it.map(i=>i.q+'× '+esc(i.n)).join('; ')} · <b>${brl(vtot(v))}</b></p>
  <label style="display:block;font-size:12px;color:#555;margin-bottom:4px">Motivo da exclusão (obrigatório)</label>
  <textarea id="smot" rows="3" maxlength="255" placeholder="Ex.: erro de lançamento, consignação cancelada, produto defeituoso..." style="width:100%;font:inherit;font-size:13px;margin-top:4px;padding:6px;border:1px solid #bbb;border-radius:4px"></textarea>
  <p id="serr" style="color:#b71c1c;font-size:12px;min-height:16px;margin:6px 0 0 0"></p>
  <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:10px"><button class="g" id="scancel" style="padding:6px 14px;font-size:13px">Cancelar</button><button class="del" id="sok" style="padding:6px 16px;font-size:13px">Excluir definitivamente</button></div></div>`;
  m.style.display='flex';document.getElementById('smot').focus();
  document.getElementById('scancel').onclick=()=>{closeDelSale();render();};
  document.getElementById('sok').onclick=async()=>{
    const mo=document.getElementById('smot').value.trim(),er=document.getElementById('serr');
    if(mo.length<3){er.textContent='Informe o motivo da exclusão (mín. 3 caracteres).';document.getElementById('smot').focus();return;}
    try{await api('venda_op',{id:vid,op:'venda_excluir',m:mo});closeDelSale();okSale=0;await carregar();notify('Registro excluído. O motivo ficou registrado no histórico.','sucesso')}catch(x){if(x.message!='login')er.textContent=x.message}
  };
}
function closeDelSale(){const m=document.getElementById('modal');m.style.display='none';m.innerHTML='';SELV={vid:0};}

// ---- Modal: montagem de produto composto ----
let MON={pid:0,q:0,dt:'',m:''};
function openMontarModal(i){
  const p=S.prod[i];if(!p||p.tipo!=='composto')return;
  MON.pid=p.id;MON.q=1;MON.dt=hoje();MON.m='';
  const m=document.getElementById('modal');
  const comps=p.comp||[];
  let rows=comps.map(c=>{
    const cp=S.prod.find(x=>x.cod===c.cod);
    const avail=cp?disp(cp):0;
    const needPerUnit=Math.floor(c.q||1);
    return `<tr style="font-size:12px"><td style="padding:3px 4px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><span title="${esc(cp?cp.n:c.cod)}">${esc(cp?cp.n:c.cod)}</span><span style="color:#777;font-size:11px"> ${esc(cp?cp.cod:c.cod)}</span></td><td class="c" style="padding:3px 4px">${needPerUnit}</td><td class="c" style="padding:3px 4px">${avail}</td><td class="c" style="padding:3px 4px"><b style="color:${avail<needPerUnit?'#b71c1c':'inherit'}">${Math.floor(avail/needPerUnit)}</b></td></tr>`;
  }).join('');
  const maxKits=comps.length?Math.min(...comps.map(c=>{const cp=S.prod.find(x=>x.cod===c.cod);return cp?Math.floor(disp(cp)/(c.q||1)):0})):0;
  m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true" style="max-width:720px;width:95vw;max-height:none;overflow:visible;padding:12px"><h2 style="border-color:#f57c00;margin:0 0 6px 0;font-size:15px">Montar ${esc(p.n)} #${esc(p.cod)}</h2>
  <p style="font-size:13px;margin:0 0 8px 0">Baixa estoque dos componentes e adiciona ${esc(p.n)} ao estoque.</p>
  <p style="font-size:13px;margin:0 0 8px 0"><b>Estoque atual:</b> ${disp(p)} un · <b>Máximo possível:</b> <span id="monmax">${maxKits}</span> un</p>
  <table style="width:100%;border-collapse:collapse;font-size:12px"><thead><tr style="border-bottom:2px solid #f57c00"><th style="text-align:left;padding:4px 4px;font-size:12px">Componente</th><th style="text-align:center;padding:4px 4px;font-size:12px;width:80px">Qtd/un</th><th style="text-align:center;padding:4px 4px;font-size:12px;width:90px">Disponível</th><th style="text-align:center;padding:4px 4px;font-size:12px;width:100px">Máximo kits</th></tr></thead><tbody>${rows}</tbody></table>
  <div class="fbar" style="margin-top:10px"><label>Quantidade a montar<input type="number" id="monq" min="1" step="1" value="1" style="width:100px"></label><label>Data<input type="date" id="mondt" value="${esc(MON.dt)}"></label></div>
  <label style="display:block;font-size:12px;color:#555;margin-bottom:4px">Motivo (obrigatório)</label>
  <textarea id="monm" rows="2" maxlength="255" placeholder="Ex.: montagem de lote para entrega" style="width:100%;font:inherit;font-size:13px;margin-top:4px;padding:6px;border:1px solid #bbb;border-radius:4px"></textarea>
  <p id="monerr" style="color:#b71c1c;font-size:12px;min-height:16px;margin:6px 0 0 0"></p>
  <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:10px"><button class="g" id="mcancel" style="padding:6px 14px;font-size:13px">Cancelar</button><button class="b" id="msave" style="padding:6px 16px;font-size:13px">Montar</button></div></div>`;
  m.style.display='flex';
  const qInp=document.getElementById('monq');const dtInp=document.getElementById('mondt');const mInp=document.getElementById('monm');
  qInp.oninput=function(){const v=Math.max(1,Math.floor(+this.value||0));if(v>maxKits){this.value=maxKits;notify('Máximo possível: '+maxKits);}MON.q=v;}
  dtInp.onchange=function(){MON.dt=this.value;}
  mInp.oninput=function(){MON.m=this.value;}
  document.getElementById('mcancel').onclick=()=>{closeMontar();render();};
  document.getElementById('msave').onclick=async()=>{
    if(!MON.m.trim()){document.getElementById('monerr').textContent='Informe o motivo da montagem.';mInp.focus();return;}
    if(!MON.dt){document.getElementById('monerr').textContent='Informe a data.';dtInp.focus();return;}
    if(MON.q<1||MON.q>maxKits){document.getElementById('monerr').textContent='Quantidade inválida.';qInp.focus();return;}
    try{await api('montar',{pid:MON.pid,q:MON.q,dt:MON.dt,m:MON.m.trim()});closeMontar();okSale=0;await carregar();notify('Montagem realizada com estoque atualizado.','sucesso')}catch(x){if(x.message!='login')document.getElementById('monerr').textContent=x.message}
  };
}
function closeMontar(){const m=document.getElementById('modal');m.style.display='none';m.innerHTML='';MON={pid:0,q:0,dt:'',m:''};}
document.addEventListener('keydown',e=>{if(e.key=='Escape'&&MON.pid){closeMontar();render();return}});
// ---- Histórico de exclusões de vendas ----
function exHistVendas(){
  if(!S.hev.length)return '<p class="hint">Nenhuma venda/consignação excluída.</p>';
  return `<div class="wrap"><table class="rt"><tr><th>Excluído em</th><th>Tipo</th><th>Cliente</th><th>Data oper.</th><th>Itens</th><th>Motivo</th></tr>
  ${S.hev.map(x=>`<tr><td>${fmtD(x.at)}</td><td class="c">${x.t=='consignacao'?'Consignação':'Venda'}</td><td class="l">${esc(x.cl)}</td><td class="c">${fmtD(x.dt)||'-'}</td><td class="l" style="white-space:normal">${(x.it||[]).map(i=>i.q+'× '+esc(i.n)).join('; ')||'-'}</td><td class="l" style="white-space:normal;min-width:220px">${esc(x.m)}</td></tr>`).join('')}</table></div>`;
}
function exHist(){
  const terms=norm(E.q).split(/\s+/).filter(Boolean),L=S.ex.filter(x=>terms.every(t=>norm(x.cod+' '+x.n+' '+x.m).includes(t)));
  if(!L.length)return '<p class="hint">Nenhum lote excluído.</p>';
  return `<div class="wrap"><table class="rt"><tr><th>Excluído em</th><th>Código</th><th>Produto</th><th>Lançado em</th><th>Produzido</th><th>Itens em vendas</th><th>Motivo</th></tr>
  ${L.map(x=>`<tr><td>${fmtD(x.at)}</td><td class="c">${esc(x.cod)}</td><td class="l">${esc(x.n)}</td><td class="c">${fmtD(x.dt)||'-'}</td><td>${x.q}</td><td>${x.v}</td><td class="l" style="white-space:normal;min-width:220px">${esc(x.m)}</td></tr>`).join('')}</table></div>`;
}
function renderEst(){const w=document.getElementById('ewrap');if(!w)return;w.innerHTML=estTable();document.getElementById('ehist').innerHTML=estHist();document.getElementById('exhist').innerHTML=exHist();document.getElementById('exhistv').innerHTML=exHistVendas();labelRT()}
function estoque(){
  const a=E.adj,p=a&&S.prod.find(x=>x.id==a.pid),sel=v=>E.st==v?'selected':'';
  const form=p?`<div class="card" style="border-left:5px solid #f57c00"><h2>Ajuste de estoque</h2>
  <p><b>${esc(p.n)}</b> · ${esc(p.cod)} · ${lcode(p)} · lançado em ${fmtD(dtl(p))} · saldo atual: <b>${disp(p)}</b></p>
  <div class="segs"><button class="seg ${a.t=='in'?'on':''}" data-et="in">Entrada (+)</button><button class="seg ${a.t=='out'?'on':''}" data-et="out">Saída (−)</button></div>
  <div class="fbar"><label>Quantidade<input data-e="q" type="number" min="1" step="1" value="${esc(a.q)}" placeholder="0"></label><label>Data do ajuste<input data-e="dt" type="date" value="${esc(a.dt)}"></label>
  <div class="fq"><label>Motivo (obrigatório)<input data-e="m" value="${esc(a.m)}" maxlength="255" placeholder="Ex.: contagem física, peça quebrada, perda, doação, reposição..."></label></div></div>
  <button class="b" id="esave">Salvar ajuste</button> <button class="g" id="ecancel">Cancelar</button></div>`:'';
  return form+`<div class="card"><h2>Controle de estoque</h2>
  <div class="segs"><button class="seg ${E.mode=='lotes'?'on':''}" data-em="lotes">Por lote</button><button class="seg ${E.mode=='prod'?'on':''}" data-em="prod">Por produto (somado)</button></div>
  <div class="fbar"><div class="fq"><label>Buscar por código ou produto<input id="efq" type="search" value="${esc(E.q)}" autocomplete="off" placeholder="Ex.: P0003 ou vitral"></label></div>
  <label>Situação<select id="efs"><option value="">Todos</option><option value="saldo" ${sel('saldo')}>Com saldo</option><option value="zero" ${sel('zero')}>Zerados</option></select></label>
  <label>Lançado de<input id="efa" type="date" value="${esc(E.a)}"></label><label>até<input id="efb" type="date" value="${esc(E.b)}"></label></div>
  <p class="hint" id="esum"></p><div id="ewrap"></div></div>
  <div class="card"><h2>Histórico de ajustes</h2><div id="ehist"></div></div>
  <div class="card"><h2>Lotes excluídos</h2><div id="exhist"></div></div>
  <div class="card"><h2>Vendas/consignações excluídas</h2><div id="exhistv"></div></div>`;
}
function labelRT(){document.querySelectorAll('table.rt').forEach(t=>{const h=[...t.rows[0].cells].map(c=>c.textContent);[...t.rows].slice(1).forEach(r=>[...r.cells].forEach((c,i)=>c.dataset.l=h[i]||''))})}
let C={id:0,n:'',tel:'',em:'',end:'',q:''};
const C0=()=>({id:0,n:'',tc:'pf',cpf:'',cnpj:'',rs:'',tel:'',em:'',end:'',q:C.q});
function clientes(){
  const ed=C.id>0;
  return `<div class="card"><h2>Cadastro de clientes</h2>
  <p><button class="b" id="clienteNovo">+ Cadastrar Cliente</button></p>
  <div class="fbar"><div class="fq"><label>Buscar<input id="cq" type="search" value="${esc(C.q)}" placeholder="Nome, telefone, e-mail ou endereço" autocomplete="off"></label></div></div>
  <p class="hint" id="csum"></p><div id="cwrap"></div></div>
  <div id="cmodal" style="display:none"></div>`;
}
function renderCli(){
  const w=document.getElementById('cwrap');if(!w)return;
  const terms=norm(C.q).split(/\s+/).filter(Boolean);
  const L=S.cli.filter(c=>terms.every(t=>norm(c.n+' '+c.tel+' '+c.em+' '+c.end+' '+c.cpf+' '+c.cnpj+' '+c.rs).includes(t)));
  document.getElementById('csum').textContent=`${L.length} de ${S.cli.length} cliente(s)`;
  w.innerHTML=L.length?`<div class="wrap"><table class="rt"><tr><th>Nome</th><th class="c">Tipo</th><th class="c">CPF / CNPJ</th><th>Razão Social</th><th>Telefones</th><th>E-mail</th><th class="c">Cadastro</th><th class="c">Vendas</th><th></th></tr>
  ${L.map(c=>`<tr><td class="l"><b>${esc(c.n)}</b></td><td class="c">${c.tc==='pj'?'PJ':'PF'}</td><td class="c">${c.tc==='pj'?(esc(c.cnpj)||'-'):(esc(c.cpf)||'-')}</td><td class="l" style="white-space:normal">${esc(c.rs)||'-'}</td><td class="l" style="white-space:normal">${esc(c.tel)||'-'}</td><td class="l">${esc(c.em)||'-'}</td><td class="c">${c.cr||'-'}</td><td class="c">${S.vendas.filter(v=>v.cid==c.id).length}</td><td class="c" style="white-space:nowrap"><button class="sm" data-cedit="${c.id}">Editar</button><button class="sm" data-cdel="${c.id}">Excluir</button></td></tr>`).join('')}</table></div>`:'<p class="hint">Nenhum cliente encontrado.</p>';
  labelRT();
}
// ===== Cadastro de cliente via modal =====
let CL={id:0,n:'',tc:'pf',cpf:'',cnpj:'',rs:'',tel:'',em:'',end:''};
// Máscaras de entrada (apenas dígitos são armazenados; formatação visual no input)
function applyMask(el, type){
  el.value = maskValue(el.value, type);
}
function maskValue(v, type){
  const d = String(v||'').replace(/\D/g, '');
  if(type === 'cpf'){
    return d.replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/, '$1.$2.$3-$4')
      .replace(/^(\d{3})(\d{3})(\d{3})(\d{1,2})$/, '$1.$2.$3-$4')
      .replace(/^(\d{3})(\d{3})(\d{1,3})$/, '$1.$2.$3')
      .replace(/^(\d{3})(\d{1,3})$/, '$1.$2')
      .replace(/^(\d{1,3})$/, '$1');
  }
  if(type === 'cnpj'){
    return d.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5')
      .replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{1,2})$/, '$1.$2.$3/$4-$5')
      .replace(/^(\d{2})(\d{3})(\d{3})(\d{1,4})$/, '$1.$2.$3/$4')
      .replace(/^(\d{2})(\d{3})(\d{3})(\d{1,3})$/, '$1.$2.$3/$4')
      .replace(/^(\d{2})(\d{3})(\d{1,3})$/, '$1.$2.$3')
      .replace(/^(\d{2})(\d{3})(\d{1,2})$/, '$1.$2.$3')
      .replace(/^(\d{2})(\d{3})(\d{1,1})$/, '$1.$2.$3')
      .replace(/^(\d{2})(\d{1,3})$/, '$1.$2')
      .replace(/^(\d{2})(\d{1,2})$/, '$1.$2')
      .replace(/^(\d{1,2})$/, '$1');
  }
  if(type === 'tel'){
    // (00) 0000-0000 ou (00) 00000-0000
    return d.replace(/^(\d{2})(\d{4})(\d{4})$/, '($1) $2-$3')
      .replace(/^(\d{2})(\d{5})(\d{4})$/, '($1) $2-$3')
      .replace(/^(\d{2})(\d{4})(\d{1,4})$/, '($1) $2-$3')
      .replace(/^(\d{2})(\d{5})(\d{1,4})$/, '($1) $2-$3')
      .replace(/^(\d{2})(\d{1,4})$/, '($1) $2')
      .replace(/^(\d{2})(\d{1,4})$/, '($1) $2')
      .replace(/^(\d{1,2})$/, '($1');
  }
  return v;
}
function apenasDigitos(v){return String(v||'').replace(/\D/g,'');}
function clientes(){
  const ed=C.id>0;
  return `<div class="card"><h2>Cadastro de clientes</h2>
  <p><button class="b" id="clienteNovo">+ Cadastrar Cliente</button></p>
  <div class="fbar"><div class="fq"><label>Buscar<input id="cq" type="search" value="${esc(C.q)}" placeholder="Nome, telefone, e-mail ou endereço" autocomplete="off"></label></div></div>
  <p class="hint" id="csum"></p><div id="cwrap"></div></div>
  <div id="cmodal" style="display:none"></div>`;
}
function renderCli(){
  const w=document.getElementById('cwrap');if(!w)return;
  const terms=norm(C.q).split(/\s+/).filter(Boolean);
  const L=S.cli.filter(c=>terms.every(t=>norm(c.n+' '+c.tel+' '+c.em+' '+c.end+' '+c.cpf+' '+c.cnpj+' '+c.rs).includes(t)));
  document.getElementById('csum').textContent=`${L.length} de ${S.cli.length} cliente(s)`;
  w.innerHTML=L.length?`<div class="wrap"><table class="rt"><tr><th>Nome</th><th class="c">Tipo</th><th class="c">CPF / CNPJ</th><th>Razão Social</th><th>Telefones</th><th>E-mail</th><th class="c">Cadastro</th><th class="c">Vendas</th><th></th></tr>
  ${L.map(c=>`<tr><td class="l"><b>${esc(c.n)}</b></td><td class="c">${c.tc==='pj'?'PJ':'PF'}</td><td class="c">${c.tc==='pj'?(esc(c.cnpj)||'-'):(esc(c.cpf)||'-')}</td><td class="l" style="white-space:normal">${esc(c.rs)||'-'}</td><td class="l" style="white-space:normal">${esc(c.tel)||'-'}</td><td class="l">${esc(c.em)||'-'}</td><td class="c">${c.cr||'-'}</td><td class="c">${S.vendas.filter(v=>v.cid==c.id).length}</td><td class="c" style="white-space:nowrap"><button class="sm" data-cedit="${c.id}">Editar</button><button class="sm" data-cdel="${c.id}">Excluir</button></td></tr>`).join('')}</table></div>`:'<p class="hint">Nenhum cliente encontrado.</p>';
  labelRT();
}
function openCL(mode,i,tc){
  if(mode==='edit'&&i!=null){
    const c=S.cli.find(x=>x.id==i);if(!c)return;
    CL={id:c.id,n:c.n,tc:c.tc||'pf',cpf:c.cpf||'',cnpj:c.cnpj||'',rs:c.rs||'',tel:c.tel||'',em:c.em||'',end:c.end||''};
  } else {
    CL={id:0,n:'',tc:tc||'pf',cpf:'',cnpj:'',rs:'',tel:'',em:'',end:''};
  }
  const isPJ=CL.tc==='pj';
  const m=document.getElementById('cmodal');
  m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true"><h2 style="margin:0 0 12px;display:flex;align-items:center;gap:8px"><span style="color:var(--accent)">👤</span> ${mode==='edit'?'Editar cliente':'Novo cliente'}</h2>
  <label style="display:flex;align-items:center;gap:8px;margin-bottom:12px"><strong style="font-size:12px">Tipo de cliente</strong>
    <label style="margin-left:8px;cursor:pointer;font-size:13px"><input name="cl_tipo" type="radio" value="pf" ${CL.tc!=='pj'?'checked':''} onchange="clTipo(this.value)"> Pessoa Física</label>
    <label style="margin-left:14px;cursor:pointer;font-size:13px"><input name="cl_tipo" type="radio" value="pj" ${CL.tc==='pj'?'checked':''} onchange="clTipo(this.value)"> Pessoa Jurídica</label>
  </label>
  <div id="cl_pf_fields" style="${isPJ?'display:none':''}">
    <label style="font-size:12px;color:var(--muted);margin-bottom:4px;display:block">Nome do Cliente *</label>
    <input data-cl="n" value="${esc(CL.n)}" maxlength="120" placeholder="Nome completo" style="width:100%"><label style="font-size:12px;color:var(--muted);margin-top:10px;margin-bottom:4px;display:block">CPF</label>
    <input data-cl="cpf" value="${esc(CL.cpf)}" maxlength="14" placeholder="000.000.000-00" style="width:100%" oninput="applyMask(this,'cpf')">
  </div>
  <div id="cl_pj_fields" style="${isPJ?'':'display:none'}">
    <label style="font-size:12px;color:var(--muted);margin-bottom:4px;display:block">Nome da Empresa (Razão Social) *</label>
    <input data-cl="rs" value="${esc(CL.rs)}" maxlength="120" placeholder="Razão social" style="width:100%"><label style="font-size:12px;color:var(--muted);margin-top:10px;margin-bottom:4px;display:block">CNPJ</label>
    <input data-cl="cnpj" value="${esc(CL.cnpj)}" maxlength="18" placeholder="00.000.000/0000-00" style="width:100%" oninput="applyMask(this,'cnpj')">
  </div>
  <label style="font-size:12px;color:var(--muted);margin-top:10px;margin-bottom:4px;display:block">Telefones</label>
  <input data-cl="tel" value="${esc(CL.tel)}" maxlength="15" placeholder="(48) 99999-0000" style="width:100%" oninput="applyMask(this,'tel')"><label style="font-size:12px;color:var(--muted);margin-top:10px;margin-bottom:4px;display:block">E-mail</label>
  <input data-cl="em" type="email" value="${esc(CL.em)}" maxlength="150" placeholder="cliente@exemplo.com" style="width:100%"><label style="font-size:12px;color:var(--muted);margin-top:10px;margin-bottom:4px;display:block">Endereço</label>
  <input data-cl="end" value="${esc(CL.end)}" maxlength="255" placeholder="Rua, número, bairro, cidade" style="width:100%">
  <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:16px"><button class="g" id="cclcancel" style="padding:6px 14px">Cancelar</button><button class="b" id="csalvarcliente" style="padding:6px 16px">Salvar</button></div></div>`;
  m.style.display='flex';
  m.style.position='fixed';
  m.style.inset='0';
  m.style.zIndex='1000';
  m.style.background='rgba(0,0,0,0.35)';
  m.style.alignItems='center';
  m.style.justifyContent='center';
  m.style.padding='16px';
  const inp=m.querySelector('input[data-cl="'+(isPJ?'rs':'n')+'"]');if(inp){inp.focus();inp.select();}
}
function clTipo(v){openCL(CL.id>0?'edit':'new',CL.id,v);}
function closeCL(){const m=document.getElementById('cmodal');m.style.display='none';m.innerHTML='';CL={id:0,n:'',tc:'pf',cpf:'',cnpj:'',rs:'',tel:'',em:'',end:''};}
async function saveCL(){
  const m=document.getElementById('cmodal');
  const get=(k)=>{const i=m.querySelector('input[data-cl="'+k+'"]');return i?i.value.trim():'';};
  const tipo=m.querySelector('input[name="cl_tipo"]:checked');CL.tc=tipo?tipo.value:'pf';
  CL.n=get('n');CL.cpf=apenasDigitos(get('cpf'));CL.cnpj=apenasDigitos(get('cnpj'));CL.rs=get('rs');CL.tel=apenasDigitos(get('tel'));CL.em=get('em');CL.end=get('end');
  if(CL.n==='')return notify('O nome do cliente é obrigatório.');
  if(CL.tc==='pj'){CL.n=CL.rs||CL.n;} // para PJ, o nome usado na lista é a razão social se preenchida
  try{
    await api('cliente',{id:CL.id,n:CL.n,tipo_cliente:CL.tc,cpf:CL.cpf,cnpj:CL.cnpj,razao_social:CL.rs,tel:CL.tel,em:CL.em,end:CL.end});
    closeCL();await carregar();notify(modeEdit?'Cliente alterado.':'Cliente cadastrado.','sucesso');
  }catch(x){if(x.message!=='login')notify(x.message);}
}
let modeEdit=false;
let usuSubTab='listar',usuPagina=1,usuQ='',usuNivel=0,usuAtivo='';
let usuEditId=0,nivEditId=0;
function usuarios(){
  return `<div class="card"><h2>Usuários e Permissões</h2>
  <p class="hint">Gerencie usuários, níveis de acesso e permissões. As alterações valem imediatamente.</p>
  <div class="fbar"><div class="fq" style="flex:1 1 260px"><label>Área<select id="usuSub" onchange="renderUsuarios()">
    <option value="">Selecione a área</option>
    <option value="listar">Usuários</option>
    <option value="niveis">Níveis de acesso</option>
    <option value="permissoes">Permissões</option>
    <option value="log">Log de atividades</option>
  </select></label></div></div>
  <div id="usuWrap"></div></div>`;
}
function renderUsuarios(){
  const w=document.getElementById('usuWrap');if(!w)return;
  const el=document.getElementById('usuSub');if(el)usuSubTab=el.value;
  if(usuSubTab==='listar')renderUsuariosList(w);
  else if(usuSubTab==='niveis')renderNiveis(w);
  else if(usuSubTab==='permissoes')renderPermissoes(w);
  else if(usuSubTab==='log')renderLog(w);
  else w.innerHTML='<p class="hint">Selecione uma área acima para começar.</p>';
}
function renderUsuariosList(w){
  const terms=norm(usuQ).split(/\s+/).filter(Boolean);
  let lista=S.usuarios||[];
  lista=lista.filter(u=>terms.every(t=>norm(u.nome+' '+u.usuario+' '+u.email).includes(t)));
  if(usuNivel>0)lista=lista.filter(u=>u.nivel_id==usuNivel);
  if(usuAtivo!=='')lista=lista.filter(u=>u.ativo==(+usuAtivo));
  const total=lista.length;
  const ini=(usuPagina-1)*20,fim=ini+20;const page=lista.slice(ini,fim);
  const niveis={};
  (S.niveis||[]).forEach(n=>{niveis[n.id]=n.nome;});
  const ativos=lista.filter(u=>u.ativo==1).length;
  const inativos=total-ativos;
  w.innerHTML=`
  <div class="fbar" style="margin-top:10px">
    <div class="fq" style="flex:1 1 300px"><label>Buscar<input id="usuQ" type="search" value="${esc(usuQ)}" placeholder="Nome, usuário ou e-mail"></label></div>
    <div class="fq"><label>Nível<select id="usuFiltroNivel"><option value="">Todos</option>${Object.entries(niveis).map(([id,n])=>`<option value="${id}" ${usuNivel==+id?'selected':''}>${esc(n)}</option>`).join('')}</select></label></div>
    <div class="fq"><label>Status<select id="usuFiltroAtivo"><option value="">Todos</option><option value="1" ${usuAtivo=='1'?'selected':''}>Ativo</option><option value="0" ${usuAtivo=='0'?'selected':''}>Inativo</option></select></label></div>
  </div>
  <div class="fbar" style="gap:6px">
    <span class="badge ${ativos?'badge-ativo':'badge-inativo'}">${ativos} ativo(s)</span>
    <span class="badge ${inativos?'badge-inativo':'badge-ativo'}">${inativos} inativo(s)</span>
    <span class="badge">Total ${total}</span>
    <button class="b" id="usuNovo">+ Novo usuário</button>
  </div>
  ${page.length?`<table class="rt usuarios"><tr><th>Nome</th><th>Usuário</th><th>E-mail</th><th>Nível</th><th>Status</th><th>Último acesso</th><th>Cadastro</th><th>Ações</th></tr>
  ${page.map(u=>`<tr><td class="l"><b>${esc(u.nome)}</b></td><td class="l">${esc(u.usuario)}</td><td class="l">${esc(u.email)||'-'}</td><td class="l">${esc(niveis[u.nivel_id]||'-')}</td><td class="c"><span class="badge ${u.ativo==1?'badge-ativo':'badge-inativo'}">${u.ativo==1?'Ativo':'Inativo'}</span></td><td class="l">${u.ultimo_acesso||'-'}</td><td class="l">${u.criado_em||'-'}</td><td class="c" style="white-space:nowrap">
    <button class="sm" data-uedit="${u.id}">Editar</button>
    <button class="sm" data-ublock="${u.id}">${u.ativo==1?'Bloquear':'Desbloquear'}</button>
    <button class="sm" data-usenha="${u.id}">Redefinir senha</button>
    <button class="sm" data-uexcluir="${u.id}" style="color:var(--error)">Excluir</button>
  </td></tr>`).join('')}</table>
  <div style="margin-top:8px;display:flex;gap:6px;align-items:center">
    <button class="sm" ${usuPagina<=1?'disabled':''} data-upag="${usuPagina-1}">Anterior</button>
    <span class="hint">Página ${usuPagina} de ${Math.ceil(total/20)||1}</span>
    <button class="sm" ${fim>=total?'disabled':''} data-upag="${usuPagina+1}">Próximo</button>
  </div>`:`<p class="hint">Nenhum usuário encontrado.</p>`}`;
  labelRT();
}
function abrirUsuarioModal(id){
  usuEditId=id||0;
  const ed=usuEditId>0;const u=(S.usuarios||[]).find(x=>x.id==usuEditId)||{};
  const niveisOpt=(S.niveis||[]).map(n=>`<option value="${n.id}" ${ed&&u.nivel_id==n.id?'selected':''}>${esc(n.nome)}</option>`).join('');
  const el=document.getElementById('modal');
  el.innerHTML=`<div class="modal-conteudo" role="dialog" aria-modal="true"><h3>${ed?'Editar usuário':'Novo usuário'}</h3>
  <div class="fbar"><div class="fq" style="flex:1 1 100%"><label>Nome completo <input type="text" id="usNome" value="${esc(ed?u.nome:'')}" maxlength="120"></label></div></div>
  <div class="fbar"><div class="fq" style="flex:1 1 100%"><label>E-mail <input type="email" id="usEmail" value="${esc(ed?u.email:'')}" maxlength="150"></label></div></div>
  <div class="fbar"><div class="fq" style="flex:1 1 100%"><label>Nome de usuário <input type="text" id="usUsuario" value="${esc(ed?u.usuario:'')}" maxlength="60"></label></div></div>
  ${!ed?`<div class="fbar"><div class="fq" style="flex:1 1 100%"><label>Senha inicial <input type="password" id="usSenha" placeholder="Mínimo 6 caracteres"></label></div><div class="fq" style="flex:1 1 100%"><label>Confirmar senha <input type="password" id="usSenha2" placeholder="Repita a senha"></label></div></div>`:''}
  <div class="fbar"><div class="fq" style="flex:1 1 100%"><label>Nível de acesso <select id="usNivel">${niveisOpt}</select></label></div></div>
  <div class="fbar"><div class="fq"><label>Status<select id="usAtivo"><option value="1" ${ed&&u.ativo? 'selected':''}>Ativo</option><option value="0" ${ed&&!u.ativo?'selected':''}>Inativo</option></select></label></div></div>
  <div class="modal-botoes"><button class="b" id="usSalvar">${ed?'Salvar':'Criar'}</button> <button class="g" id="usFechar">Fechar</button></div><span id="usMsg"></span></div>`;
  el.style.display='block';
  document.getElementById('usFechar').onclick=function(){document.getElementById('modal').style.display='none';};
  document.getElementById('usSalvar').onclick=async function(){
    const nome=document.getElementById('usNome').value.trim(),email=document.getElementById('usEmail').value.trim(),usuario=document.getElementById('usUsuario').value.trim();
    const nivel=+document.getElementById('usNivel').value,ativo=+document.getElementById('usAtivo').value;
    const msg=document.getElementById('usMsg');msg.textContent='';
    if(!nome)return msg.textContent='Informe o nome.';
    if(email!==''&&!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email))return msg.textContent='E-mail inválido.';
    if(!usuario)return msg.textContent='Informe o nome de usuário.';
    if(!ed){const s1=document.getElementById('usSenha').value,s2=document.getElementById('usSenha2').value;if(s1!==s2)return msg.textContent='Senha e confirmação não coincidem.';if(s1.length<6)return msg.textContent='A senha deve ter pelo menos 6 caracteres.';}
    try{
      if(ed){await api('usuarios',{op:'editar',id:usuEditId,nome,email,usuario,nivel_id:nivel,ativo});}
      else {await api('usuarios',{op:'criar',nome,email,usuario,senha:document.getElementById('usSenha').value,confirma_senha:document.getElementById('usSenha2').value,nivel_id:nivel,ativo});}
      document.getElementById('modal').style.display='none';await carregarUsuarios();notify(ed?'Usuário atualizado.':'Usuário criado.','sucesso');renderUsuarios();
    }catch(x){msg.textContent=x.message;}
  };
}
async function carregarUsuarios(){
  try{const d=await api('usuarios',{op:'listar',q:usuQ,nivel_id:usuNivel,ativo:usuAtivo,pagina:usuPagina});S.usuarios=d.data||[];}catch(e){S.usuarios=[];notify(e.message||'Não foi possível carregar usuários','erro');}
}
function excluirUsuario(id){
  const u=(S.usuarios||[]).find(x=>x.id==id);if(!u)return;
  if(!confirm(`Excluir o usuário "${u.nome}"? Esta ação não pode ser desfeita.`))return;
  try{api('usuarios',{op:'excluir',id}).then(async()=>{notify('Usuário excluído.','sucesso');await carregarUsuarios();renderUsuarios();}).catch(x=>notify(x.message));}catch(e){}
}
function bloquearUsuario(id,ativo){
  const u=(S.usuarios||[]).find(x=>x.id==id);
  if(!confirm((ativo?'Desbloquear':'Bloquear')+` o usuário "${esc(u.nome)}"?`))return;
  try{api('usuarios',{op:ativo?'desbloquear':'bloquear',id}).then(async()=>{notify(ativo?'Usuário desbloqueado.':'Usuário bloqueado.','sucesso');await carregarUsuarios();renderUsuarios();}).catch(x=>notify(x.message));}catch(e){}
}

// ----- Redefinição de senha por administrador -----
function abrirNovaSenhaModal(id){
  const u=(S.usuarios||[]).find(x=>x.id==id);if(!u)return;
  const el=document.getElementById('modal');
  el.innerHTML=`<div class="modal-conteudo" role="dialog" aria-modal="true"><h3>Nova senha para ${esc(u.nome)}</h3>
  <p class="hint">Defina uma senha temporária. Informe o usuário por outro meio (o sistema não envia e-mails).</p>
  <div class="fbar"><div class="fq" style="flex:1 1 100%"><label>Nova senha <input type="password" id="nsSenha" placeholder="Mínimo 6 caracteres"></label></div></div>
  <div class="fbar"><div class="fq" style="flex:1 1 100%"><label>Confirmar senha <input type="password" id="nsSenha2" placeholder="Repita a senha"></label></div></div>
  <div class="modal-botoes"><button class="b" id="nsSalvar">Salvar</button> <button class="g" id="nsFechar">Fechar</button></div><span id="nsMsg"></span></div>`;
  el.style.display='block';
  document.getElementById('nsFechar').onclick=function(){document.getElementById('modal').style.display='none';};
  document.getElementById('nsSalvar').onclick=async function(){
    const senha=document.getElementById('nsSenha').value,senha2=document.getElementById('nsSenha2').value;const msg=document.getElementById('nsMsg');msg.textContent='';
    if(senha!==senha2)return msg.textContent='Senha e confirmação não coincidem.';
    if(senha.length<6)return msg.textContent='A senha deve ter pelo menos 6 caracteres.';
    try{
      await api('redefinir-senha',{id,senha});
      document.getElementById('modal').style.display='none';notify('Senha redefinida.','sucesso');
    }catch(x){msg.textContent=x.message;}
  };
}

// ----- Níveis de acesso -----
function renderNiveis(w){
  w.innerHTML=`<div class="fbar" style="margin-top:10px;gap:6px"><button class="b" id="nivNovo">+ Novo nível</button></div>
  <table class="rt usuarios"><tr><th>Nome</th><th>Descrição</th><th>Tipo</th><th>Ações</th></tr>
  ${(S.niveis||[]).map(n=>`<tr><td class="l"><b>${esc(n.nome)}</b></td><td class="l">${esc(n.descricao)}</td><td class="c">${n.tipo_sistema==='sistema'?'Sistema':'Personalizado'}</td><td class="c" style="white-space:nowrap">
    ${n.tipo_sistema==='sistema'?'<span class="hint">sistema</span>':`<button class="sm" data-nedit="${n.id}">Editar</button><button class="sm" data-nexcluir="${n.id}" style="color:var(--error)">Excluir</button>`}
  </td></tr>`).join('')}</table>`;
  labelRT();
}
function abrirNivelModal(id){
  nivEditId=id||0;const ed=nivEditId>0;const n=(S.niveis||[]).find(x=>x.id==nivEditId)||{};
  const el=document.getElementById('modal');
  el.innerHTML=`<div class="modal-conteudo" role="dialog" aria-modal="true"><h3>${ed?'Editar nível':'Novo nível de acesso'}</h3>
  <div class="fbar"><div class="fq" style="flex:1 1 100%"><label>Nome <input type="text" id="nvNome" value="${esc(ed?n.nome:'')}" maxlength="60"></label></div></div>
  <div class="fbar"><div class="fq" style="flex:1 1 100%"><label>Descrição <input type="text" id="nvDesc" value="${esc(ed?n.descricao:'')}" maxlength="255"></label></div></div>
  <div class="modal-botoes"><button class="b" id="nvSalvar">${ed?'Salvar':'Criar'}</button> <button class="g" id="nvFechar">Fechar</button></div><span id="nvMsg"></span></div>`;
  el.style.display='block';
  document.getElementById('nvFechar').onclick=function(){document.getElementById('modal').style.display='none';};
  document.getElementById('nvSalvar').onclick=async function(){
    const nome=document.getElementById('nvNome').value.trim(),desc=document.getElementById('nvDesc').value.trim();const msg=document.getElementById('nvMsg');msg.textContent='';
    if(!nome)return msg.textContent='Informe o nome do nível.';
    try{
      if(ed){await api('niveis-acesso',{op:'editar',id:nivEditId,nome,descricao:desc});}
      else {await api('niveis-acesso',{op:'criar',nome,descricao:desc});}
      document.getElementById('modal').style.display='none';await carregarNiveis();notify(ed?'Nível atualizado.':'Nível criado.','sucesso');renderUsuarios();
    }catch(x){msg.textContent=x.message;}
  };
}
async function carregarNiveis(){try{const d=await api('niveis-acesso',{op:'listar'});S.niveis=d.data||[];}catch(e){S.niveis=[];}}
function excluirNivel(id){
  if(!confirm('Excluir este nível de acesso? Usuários vinculados impedirão a exclusão.'))return;
  try{api('niveis-acesso',{op:'excluir',id}).then(async()=>{notify('Nível excluído.','sucesso');await carregarNiveis();renderUsuarios();}).catch(x=>notify(x.message));}catch(e){}
}

// ----- Permissões -----
function renderPermissoes(w){
  const niv=(S.niveis||[]).map(n=>`<option value="${n.id}">${esc(n.nome)}</option>`).join('');
  w.innerHTML=`<div class="fbar" style="margin-top:10px"><div class="fq" style="flex:1 1 300px"><label>Nível de acesso<select id="pmNivel">${niv}</select></label></div></div>
  <div id="pmWrap"></div>`;
  document.getElementById('pmNivel').onchange=async function(){await carregarPermissoes(+this.value);};
  if(S.niveis&&S.niveis.length){carregarPermissoes(+S.niveis[0].id);}
}
async function carregarPermissoes(nivel){
  const w=document.getElementById('pmWrap');if(!w)return;
  try{const d=await api('permissoes',{op:'listar',nivel_id:nivel});const perms={};(d.data||[]).forEach(p=>{perms[p.modulo]={ver:!!p.ver,criar:!!p.criar,editar:!!p.editar,excluir:!!p.excluir};});
  const modulos=['dashboard','produtos','pedidos','clientes','estoque','producao','financeiro','relatorios','configuracoes','usuarios'];
  const rotulo={dashboard:'Dashboard',produtos:'Produtos',pedidos:'Pedidos',clientes:'Clientes',estoque:'Estoque',producao:'Produção',financeiro:'Financeiro',relatorios:'Relatórios',configuracoes:'Configurações',usuarios:'Usuários'};
  w.innerHTML=`<table class="rt usuarios"><tr><th>Módulo</th><th>Visualizar</th><th>Criar</th><th>Editar</th><th>Excluir</th></tr>
  ${modulos.map(m=>`<tr><td class="l"><b>${rotulo[m]||m}</b></td><td class="c"><label><input type="checkbox" data-pm="${m}" data-op="ver" ${perms[m]&&perms[m].ver?'checked':''}></label></td><td class="c"><label><input type="checkbox" data-pm="${m}" data-op="criar" ${perms[m]&&perms[m].criar?'checked':''}></label></td><td class="c"><label><input type="checkbox" data-pm="${m}" data-op="editar" ${perms[m]&&perms[m].editar?'checked':''}></label></td><td class="c"><label><input type="checkbox" data-pm="${m}" data-op="excluir" ${perms[m]&&perms[m].excluir?'checked':''}></label></td></tr>`).join('')}</table>
  <div class="fbar" style="margin-top:10px"><button class="b" id="pmSalvar">Salvar permissões</button></div>`;
  }catch(e){w.innerHTML='<p class="hint">Não foi possível carregar as permissões.</p>';}
  document.getElementById('pmSalvar').onclick=async function(){
    const sel=document.getElementById('pmNivel').value;const lista=[];const porModulo={};
    document.querySelectorAll('#pmWrap input[data-pm]').forEach(cb=>{
      const m=cb.dataset.pm,op=cb.dataset.op;
      if(!porModulo[m])porModulo[m]={modulo:m,ver:0,criar:0,editar:0,excluir:0};
      porModulo[m][op]=cb.checked?1:0;
    });
    Object.values(porModulo).forEach(p=>lista.push(p));
    try{await api('permissoes',{op:'salvar',nivel_id:+sel,permissoes:lista});notify('Permissões salvas.','sucesso');await carregarPermissoes(+sel);}catch(x){notify(x.message||'Erro ao salvar permissões');}
  };
}

// ----- Log de atividades -----
function renderLog(w){
  w.innerHTML=`<div class="fbar" style="margin-top:10px"><div class="fq" style="flex:1 1 300px"><label>Buscar<input id="logQ" type="search" placeholder="Ação ou usuário"></label></div></div><div id="logWrap"></div>`;
  document.getElementById('logQ').oninput=function(){carregarLog();};
  carregarLog();
}
async function carregarLog(){
  const w=document.getElementById('logWrap');if(!w)return;
  const q=document.getElementById('logQ').value.trim();
  try{
    const d=await api('log-atividades',{op:'listar',q});
    let rows=d.data||[];
    if(q){const t=norm(q);rows=rows.filter(r=>norm(r.usuario_nome+' '+r.acao+' '+r.detalhe).includes(t));}
    if(rows.length){
      w.innerHTML=`<table class="rt usuarios"><tr><th>Usuário</th><th>Ação</th><th>Detalhe</th><th>IP</th><th>Data</th></tr>
      ${rows.map(r=>`<tr><td class="l">${esc(r.usuario_nome)}</td><td class="l">${esc(r.acao)}</td><td class="l">${esc(r.detalhe)}</td><td class="l">${esc(r.ip)}</td><td class="l">${r.criado_em}</td></tr>`).join('')}</table>`;
    } else {
      w.innerHTML='<p class="hint">Sem atividades registradas.</p>';
    }
  }catch(e){w.innerHTML='<p class="hint">Não foi possível carregar o log.</p>';}
}
const TABS={painel:['Painel',painel],clientes:['Clientes',clientes],produtos:['Produtos',produtos],vendas:['Vendas',vendas],consignados:['Consignados',consignados],estoque:['Estoque',estoque],simulador:['Simulador',simulador],usuarios:['Usuarios e Permissoes',usuarios],config:['Configurações',config]};

// ===== Consignados =====
let CONS={consignados:[],notificacoes:[],modal:{id:0,itens:[],cli:0,cln:'',obs:''},lastNotifId:0,lastNotifInit:false,pollTimer:null,filtro:{q:'',status:'',dataDe:'',dataAte:'',periodo:''}};
async function carregarConsignados(){
  try{const d=await api('consignado',{op:'listar'});CONS.consignados=d.consignados||[];}catch(e){CONS.consignados=[];notify(e.message);}
  try{const d=await api('consignado',{op:'notificacoes'});CONS.notificacoes=d.notificacoes||[];}catch(e){CONS.notificacoes=[];}
}
// --- Tempo real (polling): banner no topo + alerta sonoro + refresh quando o cliente da baixa via QR ---
let _consAudio=null,_consAudioOK=false;
function _getAudioCtx(){
  try{
    const AC=window.AudioContext||window.webkitAudioContext; if(!AC)return null;
    if(!_consAudio)_consAudio=new AC();
    return _consAudio;
  }catch(e){return null;}
}
// Navegadores bloqueiam audio fora de gesto do usuario: desbloqueia no primeiro clique/tecla.
function desbloquearAudioConsignado(){
  if(_consAudioOK)return;
  const ctx=_getAudioCtx(); if(!ctx)return;
  const libera=()=>{
    try{
      const tocar=()=>{ctx.resume().then(()=>{_consAudioOK=true;}).catch(()=>{});};
      if(ctx.state==='suspended')ctx.resume().then(()=>{_consAudioOK=true;}).catch(()=>{});
      else _consAudioOK=true;
    }catch(e){}
  };
  libera();
}
document.addEventListener('click',desbloquearAudioConsignado,{capture:true});
document.addEventListener('keydown',desbloquearAudioConsignado,{capture:true});
function tocarAlertaConsignado(){
  try{
    const ctx=_getAudioCtx(); if(!ctx)return;
    const beep=()=>{
      const t0=ctx.currentTime;
      [0,0.22,0.44].forEach(off=>{
        const o=ctx.createOscillator(),g=ctx.createGain();
        o.type='sine';o.frequency.value=880;
        g.gain.setValueAtTime(0.0001,t0+off);
        g.gain.exponentialRampToValueAtTime(0.25,t0+off+0.02);
        g.gain.exponentialRampToValueAtTime(0.0001,t0+off+0.18);
        o.connect(g).connect(ctx.destination);
        o.start(t0+off);o.stop(t0+off+0.2);
      });
    };
    if(ctx.state==='suspended'){ctx.resume().then(beep).catch(()=>{beep();});}
    else beep();
  }catch(e){}
}
function mostrarBannerConsignado(ultima,qtd){
  let b=document.getElementById('consBanner');
  if(!b){
    b=document.createElement('div');b.id='consBanner';
    b.style.cssText='position:fixed;top:0;left:0;right:0;z-index:120;background:#2e7d32;color:#fff;padding:14px 20px;display:flex;gap:12px;align-items:center;justify-content:space-between;box-shadow:0 4px 14px rgba(0,0,0,.35);font-size:15px';
    document.body.appendChild(b);
  }
  b.innerHTML='<span style="font-weight:700">🔔 Nova baixa de consignado!</span><span>Consignado <b>'+esc(ultima.numero)+'</b> · '+qtd+' notificacao(oes) nova(s). <b>Clique para ver</b></span><button id="consBannerX" style="background:rgba(255,255,255,.2);border:1px solid rgba(255,255,255,.5);color:#fff;border-radius:999px;width:34px;height:34px;cursor:pointer;font-size:16px;line-height:1">✕</button>';
  b.style.display='flex';
  clearTimeout(mostrarBannerConsignado.t);
  mostrarBannerConsignado.t=setTimeout(()=>{if(b)b.style.display='none';},12000);
  const fechar=()=>{if(b)b.style.display='none';};
  b.onclick=()=>{fechar();tab='consignados';render();window.scrollTo({top:0,behavior:'smooth'});};
  const x=document.getElementById('consBannerX');
  if(x)x.onclick=e=>{e.stopPropagation();fechar();};
}
async function _pollConsignados(){
  if(document.hidden)return; // nao gasta recurso com a aba oculta; o historico aparece ao voltar
  let d;
  try{d=await api('consignado',{op:'notificacoes'});}catch(e){return;} // falha de rede: silencioso, proximo tick tenta de novo
  const todas=d.notificacoes||[];
  const atualMax=todas.reduce((m,x)=>Math.max(m,+x.id||0),0);
  if(!CONS.lastNotifInit){CONS.lastNotifInit=true;CONS.lastNotifId=atualMax;CONS.notificacoes=todas;return;}
  const novas=todas.filter(x=>+x.id>CONS.lastNotifId&&!x.lida);
  if(atualMax>CONS.lastNotifId)CONS.lastNotifId=atualMax;
  if(!novas.length){CONS.notificacoes=todas;return;}
  const n=novas[novas.length-1];
  tocarAlertaConsignado();
  mostrarBannerConsignado(n,novas.length);
  // Venda pelo link do cliente altera estoque (ajustes) e consignados:
  // recarrega o load completo para Estoque/Painel refletirem sem F5.
  // Em Consignados com modal aberto, preserva a edicao em andamento.
  if(tab==='consignados'&&document.getElementById('modal')?.innerHTML){
    await carregarConsignados();
    renderConsignadosLeve();
  }else{
    await carregar();
  }
}
function renderConsignadosLeve(){
  // Atualiza apenas lista/notificacoes (os filtros nunca sao recriados, logo o
  // campo de busca mantem foco e valor durante a digitacao). Nao toca no modal.
  const app=document.getElementById('app'); if(!app)return;
  const tb=document.getElementById('consTbody');
  if(!tb){ // fallback: tela ainda nao montada com os containers
    const modal=document.getElementById('modal');
    const mHTML=modal?modal.innerHTML:'', mDisp=modal?modal.style.display:'';
    app.innerHTML=TABS.consignados[1]();
    if(modal){modal.innerHTML=mHTML;modal.style.display=mDisp;}
    return;
  }
  atualizarListaConsignados();
}
function iniciarPollConsignados(){
  if(CONS.pollTimer)return;
  CONS.pollTimer=setInterval(_pollConsignados,5000);
}
const brl2=brl; // alias legado (modulo consignados) -> canonico brl()
const fmtD2=d=>d?String(d).substring(0,10):'-'; // data ISO (compativel com filtros/comparacoes)
const fmtDH=d=>{if(!d)return'-';const s=String(d);const y=s.substring(0,4),m=s.substring(5,7),dd=s.substring(8,10),hh=s.substring(11,13),mm=s.substring(14,16);return dd+'/'+m+'/'+y+' '+hh+':'+mm;};
const fmtD3=fmtDH; // alias legado -> canonico fmtDH()
function consStatusTag(s){const c={ativo:'#1b5e20',concluido:'#1a237e',cancelado:'#b71c1c'}[s]||'#666';return '<span style="display:inline-block;padding:2px 8px;border-radius:3px;font-size:11px;color:#fff;background:'+c+'">'+s+'</span>';}
function consFiltrados(){
  const q=norm(CONS.filtro.q);
  return CONS.consignados.filter(c=>{
    if(q){
      const hay=norm((c.numero||'')+' '+(c.cliente_nome||'')+' '+(c.tel||''));
      if(!hay.includes(q))return false;
    }
    if(CONS.filtro.status&&c.status!==CONS.filtro.status)return false;
    const d=(c.data_criacao||'').substring(0,10);
    if(CONS.filtro.dataDe&&d<CONS.filtro.dataDe)return false;
    if(CONS.filtro.dataAte&&d>CONS.filtro.dataAte)return false;
    if(CONS.filtro.periodo){
      // Intervalo [ini, fim) em YYYY-MM-DD local. "Hoje" e "Ontem" sao dias exatos;
      // "semana"/"mes" sao janelas a partir de hoje (ate hoje, inclusive).
      const fmtLcl=dt=>dt.getFullYear()+'-'+String(dt.getMonth()+1).padStart(2,'0')+'-'+String(dt.getDate()).padStart(2,'0');
      const hojeStr=fmtLcl(new Date());
      const somarDias=(str,n)=>{const p=str.split('-');const dt=new Date(+p[0],+p[1]-1,+p[2]);dt.setDate(dt.getDate()+n);return fmtLcl(dt);};
      let ini=null,fim=null;
      if(CONS.filtro.periodo==='hoje'){ini=hojeStr;fim=somarDias(hojeStr,1);}
      else if(CONS.filtro.periodo==='ontem'){ini=somarDias(hojeStr,-1);fim=hojeStr;}
      else if(CONS.filtro.periodo==='semana'){ini=somarDias(hojeStr,-6);fim=somarDias(hojeStr,1);}
      else if(CONS.filtro.periodo==='mes'){const p=hojeStr.split('-');const dt=new Date(+p[0],+p[1]-1,+p[2]);dt.setMonth(dt.getMonth()-1);ini=fmtLcl(dt);fim=somarDias(hojeStr,1);}
      if(ini&&d<ini)return false;
      if(fim&&d>=fim)return false;
    }
    return true;
  });
}
function consRowsHTML(){
  const lista=consFiltrados();
  return lista.map(c=>`<tr><td class="l" data-cdet="${c.id}" style="cursor:pointer"><b>${esc(c.numero)}</b><br><small style="color:#666">${esc(c.cliente_nome||'-')}</small></td><td class="c" data-cdet="${c.id}" style="cursor:pointer">${consStatusTag(c.status)}</td><td class="c" data-cdet="${c.id}" style="cursor:pointer">${fmtDH(c.data_criacao)}</td><td class="c" data-cdet="${c.id}" style="cursor:pointer">${(c.qtd_total_itens!=null?c.qtd_total_itens:0)}</td><td class="n" data-cdet="${c.id}" style="cursor:pointer">${brl(c.valor_total)}</td><td class="n" data-cdet="${c.id}" style="cursor:pointer">${brl(c.valor_vendido)}</td><td class="n" data-cdet="${c.id}" style="cursor:pointer">${brl((c.valor_total||0)-(c.valor_vendido||0))}</td><td class="c"><div class="cons-acoes"><button class="sm" data-cpdf="${c.id}">PDF</button><button class="sm" data-cqr="${c.id}">QR</button>${c.status==='ativo'?`<button class="sm" data-cdev="${c.id}">Devolver</button><button class="sm" data-cadd="${c.id}" style="background:#1a5e20;color:#fff;border:none;border-radius:4px">+ Adicionar</button>`:''}</div></td></tr>`).join('')||'<tr><td colspan="8" class="c">Nenhum consignado cadastrado.</td></tr>';
}
function consNotifsHTML(){
  return CONS.notificacoes.map(n=>`<div style="display:flex;justify-content:space-between;padding:4px 0;border-bottom:1px solid #eee;font-size:12px"><div style="flex:1"><b style="color:#f57c00">Nova venda</b> - consignado <b>${esc(n.numero)}</b><small style="color:#666"> · ${fmtD2(n.data_criacao)}</small></div><span class="${n.lida?'':'on'}" style="font-size:10px">${n.lida?'lida':'nova'}</span> <button class="sm" style="padding:2px 6px;font-size:11px" data-cnread="${n.id}">${n.lida?'OK':'Marcar lida'}</button></div>`).join('')||'<div style="font-size:12px;color:#666;padding:8px">Sem notificações.</div>';
}
// Atualiza SOMENTE a lista e as notificacoes. Os campos de filtro (busca/selects/datas)
// ficam fora e nunca sao recriados — o input mantem foco, valor e cursor durante a digitacao.
function atualizarListaConsignados(){
  const tb=document.getElementById('consTbody'); if(tb)tb.innerHTML=consRowsHTML();
  const nt=document.getElementById('consNotifs'); if(nt)nt.innerHTML=consNotifsHTML();
  const nl=CONS.notificacoes.filter(x=>!x.lida).length;
  const cnt=document.getElementById('consNotifCount');
  if(cnt){cnt.innerHTML=nl+' nova(s)';cnt.style.color=nl?'#b71c1d':'#2e7d32';}
}
function consignados(){
  const nLidas=CONS.notificacoes.filter(x=>!x.lida).length;
  const selAtivo=CONS.filtro.status==='ativo'?' selected':'';
  const selConcluido=CONS.filtro.status==='concluido'?' selected':'';
  const selHoje=CONS.filtro.periodo==='hoje'?' selected':'';
  const selOntem=CONS.filtro.periodo==='ontem'?' selected':'';
  const selSemana=CONS.filtro.periodo==='semana'?' selected':'';
  const selMes=CONS.filtro.periodo==='mes'?' selected':'';
  return `<div class="card"><div class="fbar cons-fbar" style="margin-bottom:10px;display:flex;flex-wrap:wrap;gap:8px"><div class="cons-field" style="flex:none"><span class="cons-lbl">&nbsp;</span><button class="b" id="cnovo">+ Novo consignado</button></div><div class="cons-field" style="flex:1;min-width:220px"><label class="cons-lbl" for="cbusca">Buscar (cliente, telefone ou nº)</label><input id="cbusca" type="search" placeholder="Nome, telefone ou número" value="${esc(CONS.filtro.q)}" style="width:100%;padding-left:8px;padding-right:8px;border:1px solid var(--border);border-radius:6px;background:var(--input-bg);color:var(--text)"></div><div class="cons-field"><label class="cons-lbl" for="cstatus">Status</label><select id="cstatus" style="padding-left:8px;padding-right:8px;border:1px solid var(--border);border-radius:6px;background:var(--input-bg);color:var(--text);min-width:95px"><option value="">todos</option><option value="ativo"${selAtivo}>Ativo</option><option value="concluido"${selConcluido}>Concluído</option></select></div><div class="cons-field"><label class="cons-lbl" for="cperiodo">Período</label><select id="cperiodo" style="padding-left:8px;padding-right:8px;border:1px solid var(--border);border-radius:6px;background:var(--input-bg);color:var(--text);min-width:95px"><option value="">todos</option><option value="hoje"${selHoje}>Hoje</option><option value="ontem"${selOntem}>Ontem</option><option value="semana"${selSemana}>Esta Semana</option><option value="mes"${selMes}>Este Mês</option></select></div><div class="cons-field"><label class="cons-lbl" for="cdataDe">De</label><input id="cdataDe" type="date" value="${esc(CONS.filtro.dataDe)}" style="padding-left:6px;padding-right:6px;border:1px solid var(--border);border-radius:6px;background:var(--input-bg);color:var(--text)"></div><div class="cons-field"><label class="cons-lbl" for="cdataAte">Até</label><input id="cdataAte" type="date" value="${esc(CONS.filtro.dataAte)}" style="padding-left:6px;padding-right:6px;border:1px solid var(--border);border-radius:6px;background:var(--input-bg);color:var(--text)"></div><div class="cons-field"><span class="cons-lbl">&nbsp;</span><button class="g" id="climpar" type="button">Limpar filtros</button></div><div class="cons-notif">Notificações: <b id="consNotifCount" style="color:${nLidas?'#b71c1d':'#2e7d32'}">${nLidas} nova(s)</b></div></div>
  <div class="wrap"><table class="rt"><tr><th>Nº e Cliente</th><th>Status</th><th>Data de Criação</th><th class="c">Qtd Itens</th><th class="c">Valor Inicial</th><th class="c">Valor Vendido</th><th class="c">Valor Pendente</th><th class="c">Ações</th></tr><tbody id="consTbody">${consRowsHTML()}</tbody></table></div>
  <div class="card" style="margin-top:14px"><h2 style="font-size:14px">Notificações de vendas</h2><div id="consNotifs">${consNotifsHTML()}</div></div></div>`;
}
async function openConsignadoModal(id=0){
  const m=document.getElementById('modal');
  if(id>0){
    const c=CONS.consignados.find(x=>x.id==id);
    if(!c)return notify('Consignado não encontrado.');
    CONS.modal={id:c.id,itens:[],cli:c.cliente_id||0,cln:c.cliente_nome,obs:c.observacao||''};
    try{const d=await api('consignado',{op:'detalhar',id:c.id});CONS.modal.itens=(d.consignado&&d.consignado.itens||[]).map(i=>({id:i.id,pid:i.produto_id,n:i.produto_nome,q:i.qtd_entregue,v:i.qtd_vendida,p:i.preco_unit}));}catch(e){notify(e.message);return}
    renderConsignadoModal(m,'Editar consignado '+c.numero);
  }else{
    CONS.modal={id:0,itens:[],cli:0,cln:'',obs:''};
    renderConsignadoModal(m,'Novo consignado');
  }
  m.style.display='flex';
}
async function openConsignadoAdicionarItens(id){
  const c=CONS.consignados.find(x=>x.id==id);if(!c)return notify('Consignado não encontrado.');
  CONS.modal={id:c.id,itens:[],cli:c.cliente_id||0,cln:c.cliente_nome,obs:c.observacao||''};
  try{
    const d=await api('consignado',{op:'detalhar',id:c.id});
    CONS.modal.itens=(d.consignado&&d.consignado.itens||[]).map(i=>({id:i.id,pid:i.produto_id,n:i.produto_nome,q:i.qtd_entregue,v:(i.qtd_vendida||0),p:i.preco_unit,qtd_adicionar:0}));
  }catch(e){notify(e.message);return}
  const m=document.getElementById('modal');
  m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true" style="max-width:720px;width:94vw;padding:14px"><h2 style="margin:0 0 10px 0;font-size:15px">Adicionar Itens - Consignado ${esc(c.numero)}</h2><div style="font-size:12px;color:var(--muted);margin-bottom:10px">Cliente: <b>${esc(c.cliente_nome)}</b> | Número: <b>${esc(c.numero)}</b> | Token: <b>${esc(c.token||'')}</b></div><div class="fbar" style="margin-bottom:10px"><div class="fq sbar" style="flex:1"><label>Produto<input id="cprod" placeholder="Digite o produto..."></label><div id="cres" class="sres"></div></div><label>Qtd<input id="cqtd" type="number" min="1" value="1" style="width:80px"></label><label>Preço un.<input id="cpu" type="number" step="any" value="0" style="width:100px"></label><button class="b" id="cadd">+ Adicionar</button></div>${CONS.modal.itens.length?`<div class="tbl-wrap"><table style="width:100%;border-collapse:collapse;font-size:12px"><thead><tr style="border-bottom:2px solid #f57c00"><th style="text-align:left;padding:4px 8px">Produto</th><th class="c" style="padding:4px 8px">Preço un.</th><th class="c" style="padding:4px 8px">Entregue</th><th class="c" style="padding:4px 8px">Vendido</th><th class="c" style="padding:4px 8px">Devolvida</th><th class="c" style="padding:4px 8px">Qtd a Adicionar</th><th class="c" style="padding:4px 8px">Subtotal Adicional</th><th class="c" style="padding:4px 8px">Ação</th></tr></thead><tbody>${CONS.modal.itens.map((it,k)=>`<tr style="font-size:12px"><td class="l" style="padding:4px 8px">${esc(it.n)}</td><td class="c" style="padding:4px 8px">${brl(it.p)}</td><td class="c" style="padding:4px 8px">${it.q}</td><td class="c" style="padding:4px 8px">${it.v}</td><td class="c" style="padding:4px 8px">${it.qtd_devolvida||0}</td><td class="c" style="padding:4px 8px"><input type="number" id="cqadd_${k}" type="number" min="0" step="1" value="0" style="width:70px;font-size:12px"></td><td class="c" style="padding:4px 8px" id="cqsub_${k}">R$ 0,00</td><td class="c" style="padding:4px 8px"><button class="x" data-cidel="${k}" style="padding:2px 6px;font-size:13px" aria-label="Remover item">✕</button></td></tr>`).join('')}</tbody></table></div>`:'<p class="hint">Nenhum item no consignado. Adicione produtos abaixo.</p>'}<div style="display:flex;gap:8px;justify-content:flex-end;margin-top:10px"><button class="g" id="ccancel" style="padding:6px 14px">Cancelar</button><button class="b" id="csave" style="padding:6px 16px">Salvar Adições</button></div></div>`;
  m.style.display='flex';
  const pinput=document.getElementById('cprod');
  pinput.oninput=()=>buscaProdCons(pinput.value);
  pinput.onfocus=()=>buscaProdCons(pinput.value);
  document.getElementById('cadd').onclick=()=>{
    const p=S.prod.find(x=>x.n.toLowerCase().includes(pinput.value.toLowerCase())||x.cod.toLowerCase().includes(pinput.value.toLowerCase()));
    if(!p)return notify('Produto não encontrado.');
    const q=Math.floor(+document.getElementById('cqtd').value||0),pu=parseFloat(document.getElementById('cpu').value||0);
    if(!q||!pu)return notify('Informe qtd e preço.');
    CONS.modal.itens.push({id:0,pid:p.id,n:p.n,q,qtd_vendida:0,qtd_devolvida:0,p:pu,qtd_adicionar:q});
    pinput.value='';document.getElementById('cqtd').value='1';document.getElementById('cpu').value='0';
    document.getElementById('cres').innerHTML='';
    renderConsignadoAdicionarItens(m,c.numero);
  };
  m.querySelectorAll('[data-cidel]').forEach(b=>{b.onclick=function(){const k=+this.dataset.cidel;CONS.modal.itens.splice(k,1);renderConsignadoAdicionarItens(m,c.numero);};});
  document.getElementById('csave').onclick=async()=>{
    const itens=CONS.modal.itens.filter(i=>i.qtd_adicionar>0);
    if(!itens.length)return notify('Adicione ao menos um produto com quantidade.');
    try{await api('consignado',{op:'adicionar_itens',id:CONS.modal.id,itens:itens.map(i=>({id:i.id,produto_id:i.pid,produto_nome:i.n,qtd_entregue:i.qtd_adicionar,preco_unit:i.p}))});m.style.display='none';m.innerHTML='';CONS.modal={id:0,itens:[],cli:0,cln:'',obs:''};await carregar();notify('Itens adicionados ao consignado com sucesso.','sucesso')}catch(x){if(x.message!='login')notify(x.message)}
  };
  document.getElementById('ccancel').onclick=()=>{m.style.display='none';m.innerHTML='';CONS.modal={id:0,itens:[],cli:0,cln:'',obs:''};render();};
}
function renderConsignadoAdicionarItens(m,titulo){
  const rows=CONS.modal.itens.map((it,k)=>`<tr style="font-size:12px"><td class="l" style="padding:4px 8px">${esc(it.n)}</td><td class="c" style="padding:4px 8px">${brl(it.p)}</td><td class="c" style="padding:4px 8px">${it.q}</td><td class="c" style="padding:4px 8px">${it.v||0}</td><td class="c" style="padding:4px 8px">${it.qtd_devolvida||0}</td><td class="c" style="padding:4px 8px"><input type="number" id="cqadd_${k}" min="0" step="1" value="${it.qtd_adicionar}" style="width:70px;font-size:12px" onchange="atualizaQtdAdicionar(${k},this.value)"></td><td class="c" style="padding:4px 8px" id="cqsub_${k}">${brl(it.qtd_adicionar*it.p)}</td><td class="c" style="padding:4px 8px"><button class="x" data-cidel="${k}" style="padding:2px 6px;font-size:13px" aria-label="Remover item">✕</button></td></tr>`).join('');
  m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true" style="max-width:720px;width:94vw;padding:14px"><h2 style="margin:0 0 10px 0;font-size:15px">Adicionar Itens - Consignado ${esc(CONS.modal.cln||CONS.modal.cln||'')}</h2><div style="font-size:12px;color:var(--muted);margin-bottom:10px">Cliente: <b>${esc(CONS.modal.cln)}</b> | Número: <b>${esc(CONS.modal.cln||'')}</b></div><div class="fbar" style="margin-bottom:10px"><div class="fq sbar" style="flex:1"><label>Produto<input id="cprod" placeholder="Digite o produto..."></label><div id="cres" class="sres"></div></div><label>Qtd<input id="cqtd" type="number" min="1" value="1" style="width:80px"></label><label>Preço un.<input id="cpu" type="number" step="any" value="0" style="width:100px"></label><button class="b" id="cadd">+ Adicionar</button></div>${CONS.modal.itens.length?`<div class="tbl-wrap"><table style="width:100%;border-collapse:collapse;font-size:12px"><thead><tr style="border-bottom:2px solid #f57c00"><th style="text-align:left;padding:4px 8px">Produto</th><th class="c" style="padding:4px 8px">Preço un.</th><th class="c" style="padding:4px 8px">Qtd Entregue</th><th class="c" style="padding:4px 8px">Qtd Vendido</th><th class="c" style="padding:4px 8px">Qtd Devolvida</th><th class="c" style="padding:4px 8px">Qtd a Adicionar</th><th class="c" style="padding:4px 8px">Subtotal Adicional</th><th class="c" style="padding:4px 8px">Ação</th></tr></thead><tbody>${rows}</tbody></table></div>`:'<p class="hint">Nenhum item adicionado. Adicione produtos abaixo.</p>'}<div style="display:flex;gap:8px;justify-content:flex-end;margin-top:10px"><button class="g" id="ccancel" style="padding:6px 14px">Cancelar</button><button class="b" id="csave" style="padding:6px 16px">Salvar Adições</button></div></div>`;
  document.getElementById('cadd').onclick=()=>{
    const p=S.prod.find(x=>x.n.toLowerCase().includes(document.getElementById('cprod').value.toLowerCase())||x.cod.toLowerCase().includes(document.getElementById('cprod').value.toLowerCase()));
    if(!p)return notify('Produto não encontrado.');
    const q=Math.floor(+document.getElementById('cqtd').value||0),pu=parseFloat(document.getElementById('cpu').value||0);
    if(!q||!pu)return notify('Informe qtd e preço.');
    CONS.modal.itens.push({id:0,pid:p.id,n:p.n,q,qtd_vendida:0,qtd_devolvida:0,p:pu,qtd_adicionar:q});
    document.getElementById('cqtd').value='1';document.getElementById('cpu').value='0';
    document.getElementById('cres').innerHTML='';
    renderConsignadoAdicionarItens(m,CONS.modal.cln);
  };
  m.querySelectorAll('[data-cidel]').forEach(b=>{b.onclick=function(){const k=+this.dataset.cidel;CONS.modal.itens.splice(k,1);renderConsignadoAdicionarItens(m,CONS.modal.cln);};});
  document.getElementById('csave').onclick=async()=>{
    const itens=CONS.modal.itens.filter(i=>i.qtd_adicionar>0);
    if(!itens.length)return notify('Adicione ao menos um produto com quantidade.');
    try{await api('consignado',{op:'adicionar_itens',id:CONS.modal.id,itens:itens.map(i=>({id:i.id,produto_id:i.pid,produto_nome:i.n,qtd_entregue:i.qtd_adicionar,preco_unit:i.p}))});m.style.display='none';m.innerHTML='';CONS.modal={id:0,itens:[],cli:0,cln:'',obs:''};await carregar();notify('Itens adicionados ao consignado com sucesso.','sucesso')}catch(x){if(x.message!='login')notify(x.message)}
  };
  document.getElementById('ccancel').onclick=()=>{m.style.display='none';m.innerHTML='';CONS.modal={id:0,itens:[],cli:0,cln:'',obs:''};render();};
}
function atualizaQtdAdicionar(k,q){
  const qtd=Math.floor(q||0);
  const it=CONS.modal.itens[k];
  if(it){it.qtd_adicionar=qtd;const el=document.getElementById('cqsub_'+k);if(el)el.textContent=brl(qtd*it.p);}
}
function renderConsignadoModal(m,titulo){
  const rows=CONS.modal.itens.map((it,k)=>`<tr style="font-size:12px"><td class="l" style="padding:4px 8px">${esc(it.n)}<br><small style="color:#777">qtd vendida: ${it.q}</small></td><td class="c" style="padding:4px 8px">${it.p}</td><td class="c" style="padding:4px 8px">${it.q}</td><td class="c" style="padding:4px 8px"><button class="x" data-cidel="${k}" style="padding:2px 6px;font-size:13px" aria-label="Remover item">✕</button></td></tr>`).join('');
  m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true" style="max-width:700px;width:94vw;padding:14px"><h2 style="margin:0 0 10px 0;font-size:15px">${titulo}</h2>
  <div class="fbar" style="margin-bottom:10px"><div class="fq sbar" style="flex:1"><label>Cliente<input id="ccli" placeholder="Digite o cliente..." autocomplete="off"></label><div id="ccli_res" class="sres"></div></div><label>Observação<input id="cobs" value="${esc(CONS.modal.obs)}" style="width:100%"></label></div>
  <div class="fbar" style="margin-bottom:10px"><div class="fq sbar"><label>Produto<input id="cprod" placeholder="Digite o produto..." autocomplete="off"></label><div id="cres" class="sres"></div></div><label>Qtd<input id="cqtd" type="number" min="1" value="1" style="width:90px"></label><label>Preço un.<input id="cpu" type="number" step="any" value="0" style="width:110px"></label><button class="b" id="cadd">+ Adicionar</button></div>
  ${CONS.modal.itens.length?`<div class="tbl-wrap"><table style="width:100%;border-collapse:collapse;font-size:12px;margin-bottom:8px"><thead><tr style="border-bottom:2px solid #f57c00"><th style="text-align:left;padding:4px 8px">Produto</th><th class="c" style="padding:4px 8px">Preço un.</th><th class="c" style="padding:4px 8px">Qtd</th><th class="c" style="padding:4px 8px">Ação</th></tr></thead><tbody>${rows}</tbody></table></div>`:'<p class="hint">Nenhum item adicionado.</p>'}
  <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:10px"><button class="g" id="ccancel" style="padding:6px 14px">Cancelar</button><button class="b" id="csave" style="padding:6px 16px">${CONS.modal.id?'Salvar':'Criar consignado'}</button></div></div>`;
  document.getElementById('cobs').value=CONS.modal.obs;
  document.getElementById('cobs').oninput=function(){CONS.modal.obs=this.value;};
  const cliInput=document.getElementById('ccli');
  cliInput.value=CONS.modal.cln||'';
  cliInput.oninput=()=>buscaCliCons(cliInput.value);
  cliInput.onfocus=()=>buscaCliCons(cliInput.value);
  document.getElementById('ccancel').onclick=()=>{m.style.display='none';m.innerHTML='';CONS.modal={id:0,itens:[],cli:0,cln:'',obs:''};render();};
  document.getElementById('csave').onclick=async()=>{
    const itens=CONS.modal.itens.filter(i=>i.q>0);
    if(!CONS.modal.cli)return notify('Escolha o cliente.');
    if(!itens.length)return notify('Adicione ao menos um produto.');
    try{
      const r=await api('consignado',{op:'criar',cliente_id:CONS.modal.cli,cliente_nome:CONS.modal.cln||'',itens:itens.map(i=>({produto_id:i.pid,produto_nome:i.n,qtd_entregue:i.q,preco_unit:i.p})),observacao:document.getElementById('cobs').value});
      m.style.display='none';m.innerHTML='';CONS.modal={id:0,itens:[],cli:0,cln:'',obs:''};
      // Insere o consignado recém-criado no topo da lista para aparecer imediatamente,
      // sem depender apenas do recarregamento completo (carregar), que pode atrasar
      // em redes móveis e deixar a lista sempre um passo atrás.
      if(r&&r.id){
        const novo={id:r.id,numero:r.numero,cliente_nome:CONS.modal.cln||'',status:'ativo',data_criacao:new Date().toISOString().slice(0,16),valor_total:0,valor_vendido:0,qtd_total_itens:itens.length};
        CONS.consignados.unshift(novo);
      }
      atualizarListaConsignados();
      await carregar();
      notify('Consignado salvo.','sucesso');
    }catch(x){if(x.message!='login')notify(x.message)}
  };
  const pinput=document.getElementById('cprod');
  pinput.oninput=()=>buscaProdCons(pinput.value);
  pinput.onfocus=()=>buscaProdCons(pinput.value);
  document.getElementById('cadd').onclick=()=>{
    const p=S.prod.find(x=>x.n.toLowerCase().includes(pinput.value.toLowerCase())||x.cod.toLowerCase().includes(pinput.value.toLowerCase()));
    if(!p)return notify('Produto não encontrado.');
    const q=Math.floor(+document.getElementById('cqtd').value||0),pu=parseFloat(document.getElementById('cpu').value||0);
    if(!q||!pu)return notify('Informe qtd e preço.');
    CONS.modal.itens.push({id:Date.now(),pid:p.id,n:p.n,q,p:pu});
    pinput.value='';document.getElementById('cqtd').value='1';document.getElementById('cpu').value='0';
    document.getElementById('cres').innerHTML='';
    renderConsignadoModal(m,titulo);
  };
  m.querySelectorAll('[data-cidel]').forEach(b=>{b.onclick=function(){const k=+this.dataset.cidel;CONS.modal.itens.splice(k,1);renderConsignadoModal(m,titulo);};});
}
function buscaProdCons(q){
  const el=document.getElementById('cres');if(!el)return;
  buscaSugerida(el,q,S.prod.filter(p=>p.n),p=>p.n+' '+p.cod,(p,k)=>`<button class="sit" data-cpp="${p.id}"><span><b>${esc(p.n)}</b><small>${esc(p.cod)} · disp ${disp(p)}</small></span><span class="r">${brl(p.v)}</span></button>`,'Nenhum produto');
}
function buscaCliCons(q){
  const el=document.getElementById('ccli_res');if(!el)return;
  buscaSugerida(el,q,S.cli.filter(c=>c.n),c=>c.n+' '+(c.tel||''),(c,k)=>`<button class="sit" data-ccl="${c.id}"><span><b>${esc(c.n)}</b><small>${esc(c.tel||'')}</small></span></button>`,'Nenhum cliente');
}
document.addEventListener('click',async e=>{
  const t=e.target,d=t.dataset;
  const cpp=t.closest('[data-cpp]');
  if(cpp){const p=S.prod.find(x=>x.id==+cpp.dataset.cpp);if(p){document.getElementById('cprod').value=p.n;document.getElementById('cqtd').value='1';document.getElementById('cpu').value=p.v;document.getElementById('cres').innerHTML='';}return}
  const ccl=t.closest('[data-ccl]');
  if(ccl){const c=S.cli.find(x=>x.id==+ccl.dataset.ccl);if(c){document.getElementById('ccli').value=c.n;CONS.modal.cli=c.id;CONS.modal.cln=c.n;document.getElementById('ccli_res').innerHTML='';}return}
  const cdetCell=t.closest('[data-cdet]');if(cdetCell){const c=CONS.consignados.find(x=>x.id==+cdetCell.dataset.cdet);if(c){try{const dd=await api('consignado',{op:'detalhar',id:c.id});openConsignadoModalDetalhe(dd.consignado)}catch(x){notify(x.message)}}return}
  if(d.cdet){const c=CONS.consignados.find(x=>x.id==+d.cdet);if(c){try{const dd=await api('consignado',{op:'detalhar',id:c.id});openConsignadoModalDetalhe(dd.consignado)}catch(x){notify(x.message)}}return}
  if(d.cdev){const c=CONS.consignados.find(x=>x.id==+d.cdev);if(c){try{const dd=await api('consignado',{op:'detalhar',id:c.id});openConsignadoModalDevolver(dd.consignado)}catch(x){notify(x.message)}}return}
  if(d.cadd){const c=CONS.consignados.find(x=>x.id==+d.cadd);if(c){openConsignadoAdicionarItens(c.id);}return}
  if(d.cpdf){const cc=CONS.consignados.find(x=>x.id==+d.cpdf);if(cc){window.open(`consignado_pdf.php?id=${cc.id}`,'_blank')}return}
  if(d.cqr){const c=CONS.consignados.find(x=>x.id==+d.cqr);if(c)openQrModal(c.numero,c.token);return}
  if(d.cid){openConsignadoModal(+d.cid);return}
  if(d.cnread){try{await api('consignado',{op:'marcar_lida',id:+d.cnread});await carregarConsignados();render()}catch(x){notify(x.message)}return}
  if(t.id=='cnovo'){openConsignadoModal();return}
  if(t.id=='clienteNovo'){modeEdit=false;openCL('new');return}
  if(t.id=='ccx'){closeCL();return}
  if(t.id=='cclcancel'){closeCL();return}
  if(t.id=='csalvarcliente'){modeEdit=CL.id>0;await saveCL();return}
  if(t.id=='climpar'){
    CONS.filtro={q:'',status:'',dataDe:'',dataAte:'',periodo:''};
    const bEl=document.getElementById('cbusca'); if(bEl)bEl.value='';
    const sEl=document.getElementById('cstatus'); if(sEl)sEl.value='';
    const pEl=document.getElementById('cperiodo'); if(pEl)pEl.value='';
    const dEl=document.getElementById('cdataDe'); if(dEl)dEl.value='';
    const aEl=document.getElementById('cdataAte'); if(aEl)aEl.value='';
    atualizarListaConsignados();
    return;
  }
  if(t.id=='csave'&&document.getElementById('modal').contains(t)){/* tratado em renderConsignadoModal */return}
});
function openConsignadoModalDetalhe(c){
  const m=document.getElementById('modal');
  const rows=c.itens.map(i=>{const dev=i.qtd_devolvida||0;const rest=i.qtd_entregue-i.qtd_vendida-dev;return `<tr style="font-size:12px"><td class="l" style="padding:4px 8px">${esc(i.produto_nome)}</td><td class="c" style="padding:4px 8px">${i.qtd_entregue}</td><td class="c" style="padding:4px 8px">${i.qtd_vendida}</td><td class="c" style="padding:4px 8px">${dev}</td><td class="c" style="padding:4px 8px">${rest}</td><td class="n" style="padding:4px 8px">${brl(i.preco_unit)}</td><td class="n" style="padding:4px 8px">${brl(i.subtotal)}</td></tr>`}).join('');
  m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true" style="max-width:820px;width:94vw;padding:14px"><h2 style="margin:0 0 10px 0;font-size:15px">Consignado ${esc(c.numero)}</h2>
  <p style="font-size:12px;color:#666;margin:0 0 8px"><b>Cliente:</b> ${esc(c.cliente_nome)} &nbsp;·&nbsp; <b>Status:</b> ${consStatusTag(c.status)} &nbsp;·&nbsp; <b>Criado:</b> ${fmtD2(c.data_criacao)}</p>
  <div class="tbl-wrap"><table style="width:100%;border-collapse:collapse;font-size:12px;margin-bottom:8px"><colgroup><col style="width:32%"><col style="width:11%"><col style="width:11%"><col style="width:13%"><col style="width:11%"><col style="width:11%"><col style="width:11%"></colgroup><thead><tr style="border-bottom:2px solid #f57c00"><th style="text-align:left;padding:4px 6px">Produto</th><th class="c" style="padding:4px 6px">Entregue</th><th class="c" style="padding:4px 6px">Vendido</th><th class="c" style="padding:4px 6px">Devolvidos</th><th class="c" style="padding:4px 6px">Restante</th><th class="n" style="padding:4px 6px">Preço un.</th><th class="n" style="padding:4px 6px">Subtotal</th></tr></thead><tbody>${rows}</tbody></table></div>
  <div style="font-size:13px;text-align:right"><b>Valor total:</b> ${brl(c.valor_total)} &nbsp; <b>Vendido:</b> ${brl(c.valor_vendido)} &nbsp; <b>Pendente:</b> ${brl((c.valor_total||0)-(c.valor_vendido||0))}</div>
  <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:10px"><button class="g" id="cdclose" style="padding:6px 14px">Fechar</button><button class="b" id="cdqr" style="padding:6px 16px">Gerar QR Code</button><button class="b" id="cdpdf" style="padding:6px 16px">Gerar PDF</button></div></div>`;
  m.style.display='flex';
  document.getElementById('cdclose').onclick=()=>{m.style.display='none';m.innerHTML='';render();};
  document.getElementById('cdqr').onclick=()=>{openQrModal(c.numero,c.token);};
  document.getElementById('cdpdf').onclick=()=>{window.open('consignado_pdf.php?id='+c.id,'_blank');m.style.display='none';m.innerHTML='';render();};
}
function openConsignadoModalDevolver(c){
  const m=document.getElementById('modal');
  const itens=(c.itens||[]).filter(i=>(i.qtd_entregue-i.qtd_vendida-(i.qtd_devolvida||0))>0);
  const rows=itens.map(i=>{
    const rest=i.qtd_entregue-i.qtd_vendida-(i.qtd_devolvida||0);
    return `<tr style="font-size:12px">
      <td class="c" style="padding:4px 8px"><input type="checkbox" class="cdvchk" data-id="${i.id}" data-rest="${rest}" checked style="width:16px;height:16px;cursor:pointer"></td>
      <td class="l" style="padding:4px 8px">${esc(i.produto_nome)}<br><small style="color:#777">preço un: ${brl(i.preco_unit)}</small></td>
      <td class="c" style="padding:4px 8px">${i.qtd_entregue}</td>
      <td class="c" style="padding:4px 8px">${i.qtd_vendida}</td>
      <td class="c" style="padding:4px 8px">${i.qtd_devolvida||0}</td>
      <td class="c" style="padding:4px 8px"><b style="color:${rest<=0?'#b71c1c':'#1b5e20'}">${rest}</b></td>
      <td class="c" style="padding:4px 6px"><input type="number" class="cdvqtd" data-id="${i.id}" data-rest="${rest}" min="1" max="${rest}" value="${rest}" style="width:100%;min-width:56px;box-sizing:border-box;padding:4px 6px;font-size:13px;text-align:center;border:1px solid var(--border);border-radius:6px;background:var(--input-bg);color:var(--text)"></td>
    </tr>`;
  }).join('')||'<tr><td colspan="7" class="c" style="padding:12px">Nenhum item com saldo para devolver.</td></tr>';
  m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true" style="max-width:820px;width:94vw;padding:14px"><h2 style="margin:0 0 10px 0;font-size:15px">Devolver itens — Consignado ${esc(c.numero)}</h2>
  <p style="font-size:12px;color:#666;margin:0 0 8px"><b>Cliente:</b> ${esc(c.cliente_nome)} &nbsp;·&nbsp; <b>Status:</b> ${consStatusTag(c.status)} &nbsp;·&nbsp; Marque os produtos, ajuste a quantidade a devolver e confirme. O item volta para o estoque.</p>
  <div class="tbl-wrap"><table style="width:100%;border-collapse:collapse;font-size:12px;margin-bottom:8px"><colgroup><col style="width:64px"><col style="width:34%"><col style="width:11%"><col style="width:11%"><col style="width:13%"><col style="width:11%"><col style="width:20%"></colgroup><thead><tr style="border-bottom:2px solid #f57c00"><th class="c" style="padding:4px 6px">Devolver?</th><th style="text-align:left;padding:4px 6px">Produto</th><th class="c" style="padding:4px 6px">Entregue</th><th class="c" style="padding:4px 6px">Vendido</th><th class="c" style="padding:4px 6px">Devolvidos</th><th class="c" style="padding:4px 6px">Restante</th><th class="c" style="padding:4px 6px">Qtd a devolver</th></tr></thead><tbody>${rows}</tbody></table></div>
  <div id="cdeverro" style="color:#b71c1c;font-size:13px;min-height:16px;margin:4px 0"></div>
  <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:10px"><button class="g" id="cdvcancel" style="padding:6px 14px">Cancelar</button><button class="b" id="cdvconfirm" style="padding:6px 16px">Confirmar devolução</button></div></div>`;
  m.style.display='flex';
  document.getElementById('cdvcancel').onclick=()=>{m.style.display='none';m.innerHTML='';render();};
  m.querySelectorAll('.cdvchk').forEach(chk=>{
    chk.addEventListener('change',()=>{
      const inp=m.querySelector(`.cdvqtd[data-id="${chk.dataset.id}"]`);
      if(inp)inp.disabled=!chk.checked;
    });
  });
  document.getElementById('cdvconfirm').onclick=async()=>{
    const sel=[];
    m.querySelectorAll('.cdvchk:checked').forEach(chk=>{
      const inp=m.querySelector(`.cdvqtd[data-id="${chk.dataset.id}"]`);
      const rest=parseInt(chk.dataset.rest||0,10);
      const q=parseInt((inp&&inp.value)||'0',10);
      if(q>0)sel.push({id:+chk.dataset.id,q:Math.min(q,rest)});
    });
    const err=document.getElementById('cdeverro');
    if(!sel.length){err.textContent='Selecione ao menos um produto e informe a quantidade.';return;}
    const btn=document.getElementById('cdvconfirm');
    btn.disabled=true;btn.textContent='Processando...';
    try{
      await api('consignado',{op:'devolver',id:c.id,itens:sel});
      await carregar();
      m.style.display='none';m.innerHTML='';
      notify('Itens devolvidos ao estoque com sucesso.','sucesso');
    }catch(x){
      err.textContent=x.message||'Erro ao devolver.';
      btn.disabled=false;btn.textContent='Confirmar devolução';
    }
  };
}
function openQrModal(numero,token){
  const m=document.getElementById('modal');
  const linkUrl=(S.base||window.location.origin)+'/consignado_cliente.php?token='+token;
  m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true" style="max-width:460px;width:94vw;padding:20px;text-align:center"><h2 style="margin:0 0 12px 0;font-size:16px;color:var(--text)">QR Code - ${esc(numero)}</h2>
  <div id="qrcode" style="margin:0 auto 16px auto;max-width:240px"></div>
  <div style="background:var(--card-bg);border:1px solid var(--border);border-radius:6px;padding:10px;margin:0 auto 16px auto;max-width:400px;text-align:left">
    <div style="font-size:11px;color:var(--muted);margin-bottom:4px">Link do consignado</div>
    <span id="qrlink" style="word-break:break-all;font-size:12px;color:var(--text);display:block;margin-bottom:6px">${esc(linkUrl)}</span>
    <div style="display:flex;gap:8px;justify-content:flex-end">
      <button class="g" id="qrOpen" style="padding:6px 14px;font-size:13px">Abrir link</button>
      <button class="b" id="qrCopy" style="padding:6px 14px;font-size:13px">Copiar</button>
    </div>
  </div>
  <div style="display:flex;justify-content:flex-end"><button class="g" id="cqclose" style="padding:6px 16px">Fechar</button></div></div>`;
  m.style.display='flex';
  document.getElementById('cqclose').onclick=()=>{m.style.display='none';m.innerHTML='';render();};
  document.getElementById('qrOpen').onclick=()=>{window.open(linkUrl,'_blank');};
  document.getElementById('qrCopy').onclick=async()=>{
    try{await navigator.clipboard.writeText(linkUrl);notify('Link copiado para a área de transferência.','sucesso')}catch(e){notify('Não foi possível copiar.','erro')}
  };
  // Carrega qrcode.js via CDN (uma so vez) e gera o QR no cliente, sem depender do servidor
  if(!window.QRCode){
    const s=document.createElement('script');
    s.src='https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js';
    s.onload=()=>new QRCode(document.getElementById('qrcode'),{text:(S.base||window.location.origin)+'/consignado_cliente.php?token='+token,width:220,height:220,colorDark:'#000000',colorLight:'#ffffff',correctLevel:QRCode.CorrectLevel.H});
    document.head.appendChild(s);
  }else{
    new QRCode(document.getElementById('qrcode'),{text:window.location.origin+'/consignado_cliente.php?token='+token,width:220,height:220,colorDark:'#000000',colorLight:'#ffffff',correctLevel:QRCode.CorrectLevel.H});
  }
}
async function carregar(){const loading=document.getElementById('loading');if(loading)loading.classList.add('visible');try{const d=await api('load');S.cfg=d.cfg;S.base=d.base||'';if(!S.cfg.em && S.cfg.ed)S.cfg.em=S.cfg.ed*30;S.fil=d.fil;S.prod=d.prod.sort((a,b)=>b.id-a.id);S.vendas=d.vendas||[];S.aj=d.aj||[];S.cli=d.cli||[];S.ex=d.ex||[];S.hev=d.hev||[];S.kpiVendas=d.kpiVendas||[];S.fp=d.fp||[];S.vok=d.vok!==false;S.usuarios=[];S.niveis=[];S.usuario=d.usuario||{};S.permissoes=d.permissoes||{};S.consItens=d.consItens||[];await carregarConsignados();const cc=S.cli.find(x=>x.id==V.cid);if(V.cid&&!cc)V.cid=0;else if(cc)V.cl=cc.n;render()}finally{if(loading)loading.classList.remove('visible');}}
const NAV_ICONS={
  painel:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>',
  clientes:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M3 20c1.5-3.5 4-5 6-5s4.5 1.5 6 5"/><path d="M16 5.5a3.5 3.5 0 0 1 0 5.6M17.5 15.2c2 .6 3 2 3.5 4.8"/></svg>',
  produtos:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3z"/><path d="M12 12l8-4.5M12 12L4 7.5M12 12v9"/></svg>',
  vendas:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 7h13v9H3zM16 10h4l1 3v3h-5"/><circle cx="7" cy="18" r="1.8"/><circle cx="17" cy="18" r="1.8"/></svg>',
  consignados:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 8l8-4 8 4v8l-8 4-8-4V8z"/><path d="M4 8l8 4 8-4M12 12v8"/></svg>',
  estoque:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 8l9-5 9 5v8l-9 5-9-5V8z"/><path d="M3 8l9 5 9-5M12 13v8"/></svg>',
  simulador:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="2" width="14" height="20" rx="2"/><path d="M8 7h8M8 12h.01M12 12h.01M16 12h.01M8 16h.01M12 16h.01M16 16h.01"/></svg>',
  usuarios:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>',
  config:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19 12a7 7 0 0 0-.1-1.2l2-1.6-2-3.4-2.4 1a7 7 0 0 0-2-1.2L14 3h-4l-.5 2.6a7 7 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.6A7 7 0 0 0 5 12c0 .4 0 .8.1 1.2l-2 1.6 2 3.4 2.4-1a7 7 0 0 0 2 1.2L10 21h4l.5-2.6a7 7 0 0 0 2-1.2l2.4 1 2-3.4-2-1.6c.07-.4.1-.8.1-1.2z"/></svg>'
};
function drawerAberto(){return document.body.classList.contains('nav-open')}
function abrirDrawer(){document.body.classList.add('nav-open');const b=document.getElementById('menuBtn');if(b)b.setAttribute('aria-expanded','true');const c=document.getElementById('navClose');if(c)c.focus();}
function fecharDrawer(voltarFoco){document.body.classList.remove('nav-open');const b=document.getElementById('menuBtn');if(b)b.setAttribute('aria-expanded','false');if(voltarFoco&&b)b.focus();}
async function render(){
  const y=scrollY;
  const p=S.permissoes||{};
  const MOD_MAP={painel:'dashboard',produtos:'produtos',clientes:'clientes',estoque:'estoque',vendas:'pedidos',simulador:null,usuarios:'usuarios',config:'configuracoes',consignados:'consignados'};
  const tabsFiltrados=Object.entries(TABS).filter(([k])=>{const m=MOD_MAP[k];return !m||!p[m]||p[m].ver!==false;});
  document.getElementById('nav').innerHTML=
 '<div class="nav-drawer-head"><img src="assets/logo-unique.png" alt="" class="logo-drawer"><button type="button" id="navClose" class="nav-close" aria-label="Fechar menu">✕</button></div>'
 +'<div class="nav-items">'
 +tabsFiltrados.map(([k,[n]])=>`<button class="${k==tab?'on':''}" data-tab="${k}"><span class="nav-ico" aria-hidden="true">${NAV_ICONS[k]||''}</span><span>${n}</span></button>`).join('')
 +'</div>'
 +'<div class="nav-drawer-foot"><button id="temaBtn" title="Alternar tema" aria-label="Alternar tema">'+(tema==='dark'?'☀️ Alternar para claro':'🌙 Alternar para escuro')+'</button><button data-logout="1">Sair</button></div>';
fecharDrawer(false);
  document.getElementById('app').innerHTML=TABS[tab][1]();
  labelRT();
  if(tab=='estoque'){
    // Garante estoque atual ao abrir a aba (venda/devolucao externa via link do cliente)
    try{
      const dn=await api('consignado',{op:'notificacoes'});
      const mx=(dn.notificacoes||[]).reduce((m2,x)=>Math.max(m2,+x.id||0),0);
      if(mx>CONS.lastNotifId){CONS.lastNotifId=mx;CONS.notificacoes=dn.notificacoes||[];
        const ld=await api('load');S.aj=ld.aj||[];S.consItens=ld.consItens||[];S.vendas=ld.vendas||[];S.prod=ld.prod.sort((a,b)=>b.id-a.id);await carregarConsignados();}
    }catch(e){}
    renderEst();
  }
  if(tab=='clientes')renderCli();
  if(tab=='usuarios'){await carregarUsuarios();await carregarNiveis();usuarios();}
  if(tab=='config')renderFp();
  if(tab=='produtos'){applyFilter()}
  if(tab=='vendas')applyVFilter();
  if(tab=='consignados'){await carregarConsignados();iniciarPollConsignados();}
  scrollTo(0,y);
}
document.addEventListener('change',async e=>{
  const t=e.target;
  if(t.id=='cstatus'){CONS.filtro.status=t.value;atualizarListaConsignados();return}
  if(t.id=='cdataDe'){CONS.filtro.dataDe=t.value;atualizarListaConsignados();return}
  if(t.id=='cdataAte'){CONS.filtro.dataAte=t.value;atualizarListaConsignados();return}
  if(t.id=='cperiodo'){CONS.filtro.periodo=t.value;atualizarListaConsignados();return}
  if(t.id=='file'){const r=new FileReader();r.onload=async()=>{try{const d=JSON.parse(r.result);if(!confirm('Importar vai SUBSTITUIR todos os dados atuais pelo backup. Continuar?'))return;await api('import',{cli:d.cli,aj:d.aj,vendas:d.vendas,cfg:d.cfg,fil:d.fil||[],prod:(d.prod||[]).slice().sort((a,b)=>(a.id||0)-(b.id||0))});await carregar()}catch(x){notify('Não foi possível importar: '+x.message)}};r.readAsText(t.files[0]);t.value='';return}
  if(t.id=='pftipo'){FP.tipo=t.value;FP.a='';FP.b='';render();return}
  if(t.id=='pfdataa'){FP.a=t.value;render();return}
  if(t.id=='pfdatab'){FP.b=t.value;render();return}
  if(t.id=='usuQ'){usuQ=t.value;usuPagina=1;renderUsuarios();return}
  if(t.id=='usuFiltroNivel'){usuNivel=+t.value||0;usuPagina=1;renderUsuarios();return}
  if(t.id=='usuFiltroAtivo'){usuAtivo=t.value;usuPagina=1;renderUsuarios();return}
  if(!t.dataset.p)return;
  if(t.dataset.v){V[t.dataset.v]=t.value;render();return;}
  const path=t.dataset.p.split('.'),k=path.pop();let o=S;path.forEach(x=>o=o[x]);
  const ty=t.dataset.t;let v=t.value;
  if(ty=='n')v=parseFloat(String(v).replace(',','.'))||0;else if(ty=='i')v=parseInt(v);
  // Energia mensal divide por 30 e preenche a energia por dia automaticamente
  if(path[0]=='cfg' && k=='em'){S.cfg.em=v;S.cfg.ed=v/30;}
  if(k=='sel'&&!path.length){S.sq=0;S.sp=''}
  let ren=null;
  if(k=='n'&&path[0]=='fil'){const old=o[k];ren=[old,v];S.prod.forEach(p=>{if(p.f==old)p.f=v})}
  o[k]=v;
  if(path[0]=='prod'&&k=='n'&&o.cod)S.prod.forEach(x=>{if(x.cod==o.cod)x.n=v});
  if(path[0]=='prod')keep=+path[1];
  if(['cfg','fil','prod'].includes(path[0]))persist(path[0],path[1],ren);
  render();
});

// Formatação automática de telefone: (dd) 99999-9999
function formatarTelefone(v){
  const d=String(v).replace(/\D/g,'');
  if(d.length<=2)return d.length===2?'('+d:d;
  if(d.length<=6)return '('+d.slice(0,2)+') '+d.slice(2);
  if(d.length<=10)return '('+d.slice(0,2)+') '+d.slice(2,6)+'-'+d.slice(6);
  return '('+d.slice(0,2)+') '+d.slice(2,7)+'-'+d.slice(7);
}
document.addEventListener('input',e=>{
  const t=e.target;
  if(t.id=='cbusca'){CONS.filtro.q=t.value;atualizarListaConsignados();return}
  if(t.dataset.c==='tel'){
    const val=formatarTelefone(t.value);
    if(val!==t.value)t.value=val;
  }
});
document.addEventListener('click',async e=>{
  const t=e.target,d=t.dataset,pk=t.closest&&t.closest('[data-pick]'),ct=t.closest&&t.closest('[data-tab]');
  if(t.closest&&t.closest('#menuBtn')){drawerAberto()?fecharDrawer(true):abrirDrawer();return}
  if(t.id=='navClose'||t.id=='navBackdrop'){fecharDrawer(true);return}
  if(t.id=='temaBtn'){toggleTema();return}
  if(t.closest&&t.closest('[data-tab]')){fecharDrawer(false); /* segue o fluxo existente de troca de aba */ }
  const th=t.closest&&t.closest('th.sortable');
  if(th){const col=th.dataset.col;if(sortCol===col)sortDir=sortDir==='asc'?'desc':'asc';else{sortCol=col;sortDir='asc'};keep=-1;render();return}
  document.querySelectorAll('.sres').forEach(r=>{const sb=r.closest('.sbar');if(!sb||!sb.contains(t))r.innerHTML=''});
  const pc=t.closest&&t.closest('[data-vpc]'),pp=t.closest&&t.closest('[data-vpp]');
  const pn=t.closest&&t.closest('[data-vpn]');
  if(pc){const c=S.cli.find(x=>x.id==+pc.dataset.vpc);if(c){V.cid=c.id;V.cl=c.n;document.getElementById('vcl').value=c.n;document.getElementById('vrescl').innerHTML='';document.getElementById('vpq').focus()}return}
  if(pn){try{const r=await api('cliente',{n:V.cl.trim()});await carregar();const c=S.cli.find(x=>x.id==r.id);if(c){V.cid=c.id;V.cl=c.n}render();notify('Cliente cadastrado. Complete os dados na aba Clientes.','sucesso');const f=document.getElementById('vpq');if(f)f.focus()}catch(x){if(x.message!='login')notify(x.message)}return}
  if(pp){const p=S.prod.find(x=>x.id==+pp.dataset.vpp);if(p){V.pid=p.id;V.pn=p.n;document.getElementById('vpq').value=p.n;document.getElementById('vresp').innerHTML='';const q=document.querySelector('[data-v=q]');q.focus();q.select()}return}
  if(pk){S.sel=+pk.dataset.pick;S.sp='';S.sq=0;render();return}
  if(d.cedit){modeEdit=true;openCL('edit',+d.cedit);return}
  if(d.cdel){const c=S.cli.find(x=>x.id==+d.cdel);
    if(c&&confirm(`Excluir o cliente "${c.n}"? As vendas já registradas continuam com o nome dele.`)){
      try{await api('cliente_del',{id:c.id});if(C.id==c.id)C=C0();await carregar()}catch(x){if(x.message!='login')notify(x.message)}}return}
  if(t.id=='ccancel'){C=C0();render();return}
  if(t.id=='csave'){
    const n=C.n.trim(),em=C.em.trim();
    if(!n)return notify('Informe o nome do cliente (obrigatório).');
    if(em&&!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em))return notify('E-mail inválido.');
    try{await api('cliente',{id:C.id,n,tel:C.tel.trim(),em,end:C.end.trim()});C=C0();await carregar();notify('Cliente salvo.','sucesso');const f=document.getElementById('cn');if(f)f.focus()}
    catch(x){if(x.message!='login')notify(x.message)}return}
  if(d.em){E.mode=d.em;render();return}
  if(d.et){E.adj.t=d.et;render();return}
  if(d.eaj){E.adj={pid:+d.eaj,t:'in',q:'',dt:hoje(),m:''};render();window.scrollTo(0,0);const f=document.querySelector('[data-e=q]');if(f)f.focus();return}
  if(t.id=='ecancel'){E.adj=null;render();return}
  if(t.id=='esave'){
    const a=E.adj,q=Math.floor(+a.q||0),p=S.prod.find(x=>x.id==a.pid);
    if(!(q>0))return notify('Informe a quantidade do ajuste.');if(!a.dt)return notify('Informe a data do ajuste.');
    if(a.m.trim().length<3)return notify('O motivo do ajuste é obrigatório.');
    if(a.t=='out'&&p&&q>disp(p))return notify(`A saída é maior que o saldo do lote (${disp(p)}).`);
    try{await api('ajuste',{pid:a.pid,q:a.t=='out'?-q:q,dt:a.dt,m:a.m.trim()});E.adj=null;await carregar();notify('Ajuste de estoque registrado.','sucesso')}
    catch(x){if(x.message!='login')notify(x.message)}return}
  if(d.clone!==undefined){openPF('lot',+d.clone);return}
  if(d.edit!==undefined){openPF('edit',+d.edit);return}
  const ftt=t.closest&&t.closest('[data-ft]');if(ftt){openFT(+ftt.dataset.ft);return}
  if(d.montar!==undefined){openMontarModal(+d.montar);return}
  if(t.closest('#pfcancel')){closePF();return}
  if(t.closest('#pfsave')){await savePF();return}

  if(d.vt){V.t=d.vt;render();return}
  if(d.vdel!==undefined){V.it.splice(+d.vdel,1);render();return}
  if(d.pdf){const v=S.vendas.find(x=>x.id==+d.pdf);if(v)pdfVenda(v);return}
  if(t.id=='vadd'){
    const p=S.prod.find(x=>x.id==V.pid),q=Math.floor(+V.q||0);
    if(!p)return notify('Escolha um produto da lista de resultados.');if(q<=0)return notify('Informe a quantidade.');
    const isKit=p.tipo==='composto'&&p.tb==='kit_virtual';
    if(!isKit&&q>dispV(p))return notify(`Disponível de "${p.n}": ${dispV(p)}.`);
    const ex=V.it.find(i=>i.pid==p.id);if(ex)ex.q+=q;else V.it.push({pid:p.id,n:p.n,q,p:p.v,kit:isKit});
    V.pid='';V.pn='';V.q='';render();const nx=document.getElementById('vpq');if(nx)nx.focus();return}
  if(t.id=='vreg'){
    if(!V.cid)return notify('Escolha um cliente cadastrado na lista ou cadastre o novo cliente.');if(!V.dt)return notify('Informe a data.');if(!V.it.length)return notify('Adicione ao menos um item.');
    if(V.t==='venda'&&!V.fp)return notify('Informe a forma de pagamento.');
    if(V.t==='pedido'&&!V.de)return notify('Informe a data/hora de entrega.');
    for(const it of V.it){const p=S.prod.find(x=>x.id==it.pid);if(!(it.q>0))return notify('Quantidade inválida em "'+it.n+'".');if(p&&!it.kit&&it.q>disp(p))return notify(`Estoque insuficiente de "${it.n}" (disponível: ${disp(p)}).`)}
    try{
      if(V.id){
        console.log('EDITANDO PEDIDO:',{id:V.id,t:V.t,cid:V.cid,cl:V.cl.trim(),dt:V.dt,obs:V.obs,fp:V.fp||'',de:V.de||'',it:V.it});
        const r=await api('venda',{id:V.id,t:V.t,cid:V.cid,cl:V.cl.trim(),dt:V.dt,obs:V.obs,fp:V.fp||'',de:V.de||'',it:V.it});
        okSale=r.id;V={t:V.t,cid:0,cl:'',dt:hoje(),obs:'',fp:'',de:'',it:[],pid:'',pn:'',q:'',id:0};await carregar()
      } else {
        const r=await api('venda',{t:V.t,cid:V.cid,cl:V.cl.trim(),dt:V.dt,obs:V.obs,fp:V.fp||'',de:V.de||'',it:V.it});okSale=r.id;V={t:V.t,cid:0,cl:'',dt:hoje(),obs:'',fp:'',de:'',it:[],pid:'',pn:'',q:'',id:0};await carregar()
      }
    }catch(x){if(x.message!='login')notify(x.message)}return}
  if(d.vop){
    if(d.vop==='converter'){openConvModal(+d.vid);return}
    if(d.vop==='devolver'){openRetModal(+d.vid);return}
    if(d.vop==='excluir'){openDelSaleModal(+d.vid);return}
    if(d.vop==='editar'){editarPedido(+d.vid);return}
    const m={converter_parcial:'Converter itens selecionados em venda?',devolver_parcial:'Devolver itens selecionados ao estoque?',venda_excluir:'Excluir este registro? O motivo ficará no histórico.'}[d.vop];
    if(!confirm(m))return;
    try{await api('venda_op',{id:+d.vid,op:d.vop});okSale=0;await carregar()}catch(x){if(x.message!='login')notify(x.message)}return}
  const tabTarget=d.tab||(ct&&ct.dataset.tab);
  if(tabTarget==='alertas'){openAlertasModal();return}
  if(tabTarget){tab=tabTarget;okSale=0;E.adj=null;render();return}
  if(t.id=='pftipo'||t.id=='pfdataa'||t.id=='pfdatab')return
  if(d.uedit){abrirUsuarioModal(+d.uedit);return}
  if(d.ublock){const u=(S.usuarios||[]).find(x=>x.id==+d.ublock);bloquearUsuario(+d.ublock,u&&u.ativo==1?0:1);return}
  if(d.uexcluir){excluirUsuario(+d.uexcluir);return}
  if(d.usenha){abrirNovaSenhaModal(+d.usenha);return}
  if(t.id=='usuNovo'){abrirUsuarioModal();return}
  if(d.upag){usuPagina=+d.upag;carregarUsuarios();renderUsuarios();return}
  if(d.nedit){abrirNivelModal(+d.nedit);return}
  if(d.nexcluir){excluirNivel(+d.nexcluir);return}
  if(t.id=='nivNovo'){abrirNivelModal();return}
  if(d.logout){await api('logout',{});S.prod=[];if(CONS.pollTimer){clearInterval(CONS.pollTimer);CONS.pollTimer=null;}CONS.lastNotifInit=false;showLogin();return}
  if(t.id=='login'){var bt=document.getElementById('login'),sp=document.getElementById('lspinner');bt.disabled=true;sp.style.display='inline-block';document.getElementById('lerr').textContent='';document.getElementById('lok').textContent='';try{await api('login',{usuario:document.getElementById('lusu').value.trim(),senha:document.getElementById('lsenha').value,lembrar:document.getElementById('lembrar').checked?1:0});bt.disabled=false;sp.style.display='none';await carregar();}catch(x){bt.disabled=false;sp.style.display='none';document.getElementById('lerr').textContent=x.message}return}
  if(t.id=='fpsave'){
    const n=document.getElementById('fpn').value.trim();
    if(!n)return notify('Informe o nome da forma de pagamento.');
    try{await api('fp',{n});document.getElementById('fpn').value='';await carregar();notify('Forma de pagamento salva.','sucesso')}catch(x){if(x.message!='login')notify(x.message)}return}
  if(d.fpdel!==undefined){
    if(!confirm('Excluir esta forma de pagamento? Vendas já registradas continuam com ela.'))return;
    try{await api('fp',{op:'excluir',id:+d.fpdel});await carregar();notify('Forma de pagamento excluída.','sucesso')}catch(x){if(x.message!='login')notify(x.message)}return}
  if(d.del!==undefined){openDel(+d.del);return}
  if(t.id=='dcancel'){closeDel();return}
  if(t.id=='dok'){
    const mo=document.getElementById('dmot').value.trim(),er=document.getElementById('derr');
    if(mo.length<3){er.textContent='Informe o motivo da exclusão (obrigatório).';document.getElementById('dmot').focus();return}
    try{await api('delprod',{id:DEL,m:mo});closeDel();keep=-1;await carregar();notify('Lote excluído. O motivo ficou registrado na aba Estoque.','sucesso')}
    catch(x){if(x.message!='login')er.textContent=x.message}return}
  if(d.delf!==undefined){if(confirm('Excluir este filamento?')){S.fil.splice(+d.delf,1);render();persist('fil')}return}
  if(t.id=='fclr'){F={q:'',a:'',b:''};keep=-1;render();return}
  if(t.id=='add'){openPF('new');return}
  if(t.id=='openfil'){FIL.page=0;openFilModal();return}
  if(t.id=='exp'){const a=document.createElement('a');a.href=URL.createObjectURL(new Blob([JSON.stringify(S,null,1)],{type:'application/json'}));a.download='backup_custos_unique_formas.json';a.click()}
  if(t.id=='imp')document.getElementById('file').click();
});
document.addEventListener('keydown',e=>{
  if(e.key!=='Escape')return;
  if(drawerAberto()){fecharDrawer(true);return}
  const m=document.getElementById('ftmodal');if(m&&m.style.display!=='none'){m.style.display='none';m.innerHTML='';return}
  const p=document.getElementById('pmodal');if(p&&p.style.display!=='none'){closePF();return}
  const c=document.getElementById('cmodal');if(c&&c.style.display!=='none'){closeCL();return}
  const g=document.getElementById('modal');if(g&&g.style.display!=='none'){g.style.display='none';g.innerHTML='';return}
});
document.addEventListener('input',e=>{
  const t=e.target,k={fq:'q'}[t.id];
  if(k){F[k]=t.value;keep=-1;applyFilter()}
  if(t.id=='sbusca')buscaSim(t.value);
  const ek={efq:'q',efs:'st',efa:'a',efb:'b'}[t.id];if(ek){E[ek]=t.value;renderEst()}
  if(t.dataset.e&&E.adj)E.adj[t.dataset.e]=t.value;
  if(t.dataset.c)C[t.dataset.c]=t.value;
  if(t.dataset.pf=='n'&&!t.readOnly){const p0=t.selectionStart;t.value=t.value.toUpperCase();try{t.setSelectionRange(p0,p0)}catch(x){}}
  if(t.dataset.pf&&PF){PF.d[t.dataset.pf]=t.value;updPF();}
  if(t.dataset.pf&&t.dataset.pf.startsWith('fil.')){const path=t.dataset.pf.split('.'),k=path.pop();S.fil[+path[1]][k]=t.value;persist('fil')}
  if(t.id=='cq'){C.q=t.value;renderCli()}
  const vk={vfq:'q',vft:'t',vfa:'a',vfb:'b'}[t.id];if(vk){VF[vk]=t.value;applyVFilter()}
  if(t.dataset.v){const k=t.dataset.v;V[k]=t.value;if(k=='cl'){V.cid=0;buscaVC(t.value)}if(k=='pn'){V.pid='';buscaVP(t.value)}if(k=='de'){V.de=t.value}}
  if(t.dataset.vi){const[i,f]=t.dataset.vi.split('.'),it=V.it[+i];it[f]=parseFloat(String(t.value).replace(',','.'))||0;
    document.getElementById('vs'+i).textContent=brl(it.q*it.p);document.getElementById('vtot').textContent=brl(vtot(V))}
});
document.addEventListener('mouseover',e=>{
  const c=e.target.closest&&e.target.closest('[data-full]'),tip=document.getElementById('tip');
  if(!c||!c.dataset.full||innerWidth<=760){tip.style.display='none';return}
  tip.textContent=c.dataset.full;tip.style.display='block';
  const r=c.getBoundingClientRect();tip.style.left=Math.max(8,Math.min(r.left,innerWidth-tip.offsetWidth-8))+'px';tip.style.top=(r.bottom+4)+'px';
});
document.addEventListener('scroll',()=>{document.getElementById('tip').style.display='none'},true);
document.addEventListener('keydown',e=>{
  const t=e.target;
  if(e.key=='Escape'&&PF){closePF();return}
  if(e.key=='Escape'&&document.getElementById('modal').style.display==='flex'){closeAlertas();render();return}
  if(e.key=='Enter'&&PF&&t.dataset&&t.dataset.pf){e.preventDefault();document.getElementById('pfsave').click();return}
  if(e.key=='Escape'&&DEL){closeDel();return}
  if(e.key=='Enter'&&t.id=='dmot'&&!e.shiftKey){e.preventDefault();document.getElementById('dok').click();return}
  if(e.key=='Enter'&&t.dataset&&t.dataset.c){e.preventDefault();document.getElementById('csave').click();return}
  if(e.key=='Enter'&&t.dataset&&t.dataset.v=='q'){e.preventDefault();document.getElementById('vadd').click();return}
  const rid={sbusca:'sres',vcl:'vrescl',vpq:'vresp'}[t.id];if(!rid)return;
  const box=document.getElementById(rid),b=[...box.querySelectorAll('.sit')];
  if(e.key=='Escape'){box.innerHTML='';return}
  let k=b.findIndex(x=>x.classList.contains('on'));
  if(e.key=='Enter'&&t.id=='vcl'&&k<0){e.preventDefault();box.innerHTML='';document.getElementById('vpq').focus();return}
  if(!b.length)return;
  if(e.key=='ArrowDown'||e.key=='ArrowUp'){e.preventDefault();if(b[k])b[k].classList.remove('on');k=e.key=='ArrowDown'?(k+1)%b.length:(k<0?b.length-1:(k-1+b.length)%b.length);b[k].classList.add('on');b[k].scrollIntoView({block:'nearest'})}
  else if(e.key=='Enter'){e.preventDefault();(b[k]||b[0]).click()}
});
document.addEventListener('focusin',e=>{
  const t=e.target;
  if(t.id=='vcl')buscaVC(t.value);
  if(t.id=='vpq'&&!V.pid)buscaVP(t.value);
});
document.addEventListener('keydown',e=>{if(e.key=='Enter'&&e.target.id=='lsenha')document.getElementById('login').click();if(e.key=='Enter'&&e.target.id=='lusu')document.getElementById('lsenha').focus();});
document.addEventListener('scroll',()=>{
  document.querySelectorAll('.sres').forEach(r=>r.innerHTML='');
  document.getElementById('tip')&&(document.getElementById('tip').style.display='none');
},true);
document.addEventListener('click',e=>{
  if(e.target.classList.contains('modal') && !e.target.querySelector('.mbox')){document.getElementById('modal').style.display='none';document.getElementById('modal').innerHTML='';DEL=0;}
});
boot();
