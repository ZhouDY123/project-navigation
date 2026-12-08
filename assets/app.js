const state={categories:[],projects:[],category:'all',query:''};
const $=s=>document.querySelector(s), $$=s=>document.querySelectorAll(s);
const escapeHtml=s=>String(s).replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]));
const normalize=s=>String(s).toLocaleLowerCase('zh-CN').replace(/\s+/g,'');

async function api(action,options={}){const res=await fetch(`api.php?action=${action}`,{headers:{'Content-Type':'application/json'},...options});const data=await res.json();if(!res.ok||!data.ok)throw new Error(data.message||'操作失败');return data}
async function load(){try{const data=await api('list');state.categories=data.categories;state.projects=data.projects;renderCategories();render()}catch(e){toast(e.message);$('#empty').hidden=false;$('#empty b').textContent='数据加载失败';$('#empty span').textContent=e.message}}
function isCommon(p){return Number(p.is_featured)===1||Number(p.click_count)>0}
function categoryItems(){const counts=Object.fromEntries(state.categories.map(c=>[c.id,state.projects.filter(p=>p.category_id===c.id).length]));return [{id:'all',name:'常用项目',count:Math.min(8,state.projects.filter(isCommon).length)},...state.categories.map(c=>({...c,count:counts[c.id]}))]}
function categoryButton(c){
  const active = state.category === c.id;
  return `<button type="button" class="cat-btn ${active?'active':''}" aria-pressed="${active}" data-category="${escapeHtml(c.id)}">${escapeHtml(c.name)} <em>${c.count}</em></button>`;
}

const categoryPanel = $('#moreCategories');
const categoryGrid = $('#moreCategoryGrid');
let overflowCategories = [];

function renderCategories(){
  const nav = $('#categories');
  const expanded = !categoryPanel.hidden;
  nav.innerHTML = `<div class="category-strip">${categoryItems().map(categoryButton).join('')}</div><div class="more-wrap" hidden><button class="more-btn" type="button" aria-controls="moreCategories" aria-expanded="${expanded}">更多</button></div>`;
  requestAnimationFrame(layoutCategories);
}

function setCategoryPanel(open, returnFocus = false){
  categoryPanel.hidden = !open;
  const button = $('.more-btn');
  button?.setAttribute('aria-expanded', String(open));
  if (open) {
    updateCategoryPanel();
    categoryGrid.scrollTop = 0;
    categoryPanel.focus({preventScroll:true});
  } else if (returnFocus) button?.focus();
}

function updateCategoryPanel(){
  const availableHeight = window.innerHeight - categoryPanel.closest('.topbar').getBoundingClientRect().bottom - 24;
  categoryPanel.style.setProperty('--category-panel-height', `${Math.max(108, availableHeight)}px`);
  categoryGrid.innerHTML = overflowCategories.map(categoryButton).join('');
}

function layoutCategories(){
  const nav = $('#categories');
  const strip = $('.category-strip');
  const wrap = $('.more-wrap');
  if (!strip || !wrap) return;
  const items = categoryItems();
  const buttons = [...strip.children];
  buttons.forEach(button => { button.hidden = false; });
  const gap = parseFloat(getComputedStyle(strip).columnGap) || 0;
  const widths = buttons.map(button => button.getBoundingClientRect().width);
  const totalWidth = widths.reduce((sum, width, index) => sum + width + (index ? gap : 0), 0);
  wrap.hidden = totalWidth <= nav.clientWidth;
  const navGap = parseFloat(getComputedStyle(nav).columnGap) || 0;
  const available = wrap.hidden ? nav.clientWidth : nav.clientWidth - wrap.offsetWidth - navGap;
  let used = 0;
  overflowCategories = items.filter((category, index) => {
    used += widths[index] + (index ? gap : 0);
    buttons[index].hidden = used > available;
    return buttons[index].hidden;
  });
  wrap.classList.toggle('has-active', overflowCategories.some(category => category.id === state.category));
  if (!overflowCategories.length) setCategoryPanel(false);
  else if (!categoryPanel.hidden) updateCategoryPanel();
}
function filtered(query){
  if (query) {
    return state.projects.filter(project =>
      normalize([project.name, project.description, ...project.tags].join(' ')).includes(query)
    );
  }
  if (state.category !== 'all') {
    return state.projects.filter(project => project.category_id === state.category);
  }
  return state.projects.filter(isCommon)
    .sort((a,b) => Number(b.is_featured)-Number(a.is_featured) || Number(b.click_count)-Number(a.click_count))
    .slice(0,8);
}
function card(p){const category=state.categories.find(c=>c.id===p.category_id);return `<article class="card" tabindex="0" data-open="${p.id}"><div class="card-accent"></div><div class="card-top"><div class="card-icon">${escapeHtml(p.icon)}</div><div class="card-tools"><span class="category-label">${escapeHtml(category?.name||'项目')}</span></div></div><h3>${escapeHtml(p.name)}<span class="open-arrow">↗</span></h3><p class="card-desc">${escapeHtml(p.description||'暂无项目描述')}</p><div class="card-footer"><div class="tags">${p.tags.slice(0,2).map(t=>`<span class="tag">${escapeHtml(t)}</span>`).join('')}</div><span class="env ${p.environment}">${p.environment==='online'?'线上':'本地'}</span></div></article>`}
function render(){
  const query = normalize(state.query);
  const list = filtered(query);
  const showCommon = !query && state.category === 'all';
  $('#projectGrid').innerHTML = list.map(card).join('');
  $('#empty').hidden = list.length > 0;
  $('#projectGrid').hidden = !list.length;
  $('#projectCount').textContent = state.projects.length;
  $('#categoryCount').textContent = state.categories.length;
  $('#resultCount').textContent = `${list.length} 项`;
  $('#listTitle').textContent = query ? '全站搜索结果' :
    showCommon ? '常用项目' : state.categories.find(c => c.id === state.category)?.name || '项目';
  $('#empty b').textContent = showCommon ? '还没有常用项目' : '没有找到匹配的项目';
  $('#empty span').textContent = showCommon ? '请先从分类中打开项目，或在后台勾选“添加到前台常用”' :
    query ? '试试其他关键词' : '试试其他关键词或分类';
  renderCategories();
}
function toast(msg){const el=$('#toast');el.textContent=msg;el.classList.add('show');clearTimeout(toast.t);toast.t=setTimeout(()=>el.classList.remove('show'),2200)}
function project(id){return state.projects.find(p=>p.id===Number(id))}
function chooseCategory(button){
  state.category = button.dataset.category;
  setCategoryPanel(false);
  render();
  $('.project-container').scrollTop = 0;
  requestAnimationFrame(() => {
    const active = $('#categories .cat-btn.active:not([hidden])') || $('.more-btn');
    active?.focus({preventScroll:true});
  });
}

$('#categories').addEventListener('click', event => {
  const category = event.target.closest('[data-category]');
  if (category) chooseCategory(category);
  else if (event.target.closest('.more-btn')) setCategoryPanel(categoryPanel.hidden);
});
categoryGrid.addEventListener('click', event => {
  const category = event.target.closest('[data-category]');
  if (category) chooseCategory(category);
});
document.addEventListener('click',e=>{if(!categoryPanel.hidden&&!e.target.closest('#categories, #moreCategories'))setCategoryPanel(false);const open=e.target.closest('[data-open]');if(open){const p=project(open.dataset.open);window.open(p.url,'_blank','noopener');p.click_count=Number(p.click_count||0)+1;fetch('api.php?action=track',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id:p.id}),keepalive:true}).catch(()=>{})}});
$('#search').addEventListener('input', event => {
  state.query = event.target.value;
  render();
  $('.project-container').scrollTop = 0;
});
function syncThemeIcon(){const dark=document.documentElement.dataset.theme==='dark';$('#themeBtn').textContent=dark?'☀':'☾';$('#themeBtn').title=dark?'切换为浅色主题':'切换为深色主题'}
$('#themeBtn').addEventListener('click',()=>{const next=document.documentElement.dataset.theme==='dark'?'light':'dark';document.documentElement.dataset.theme=next;localStorage.setItem('devhub:theme',next);syncThemeIcon()});
document.documentElement.dataset.theme=localStorage.getItem('devhub:theme')|| (matchMedia('(prefers-color-scheme:dark)').matches?'dark':'light');syncThemeIcon();
document.addEventListener('keydown',e=>{if(e.key==='/'&&!['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName)){e.preventDefault();$('#search').focus()}if(e.key==='Escape'){if(!categoryPanel.hidden){e.preventDefault();setCategoryPanel(false,true);return}$('#search').value='';state.query='';render()}});
load();
let resizeTimer;window.addEventListener('resize',()=>{clearTimeout(resizeTimer);resizeTimer=setTimeout(layoutCategories,100)});
