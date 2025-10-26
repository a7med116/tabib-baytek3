// script.js — وظائف واجهة: تشخيص، بحث، خريطة، دردشة مبسطة، اشتراك، دعم
document.addEventListener('DOMContentLoaded', function(){

  // -------- تشخيص
  const diagBtn = document.getElementById('diagnoseBtn');
  const clearDiagBtn = document.getElementById('clearDiag');
  const diagInput = document.getElementById('symptomsInput');
  const diagResult = document.getElementById('diagResult');

  if(diagBtn){
    diagBtn.addEventListener('click', async ()=>{
      const s = diagInput.value.trim();
      if(!s){ diagResult.innerHTML = '<p class="muted">أدخل أعراضًا أولًا.</p>'; return; }
      diagResult.innerHTML = '<p class="muted">جاري التحليل...</p>';
      try{
        const fd = new FormData();
        fd.set('symptoms', s);
        const res = await fetch('?action=diagnose', { method: 'POST', body: fd });
        const j = await res.json();
        if(!j.ok){ diagResult.innerHTML = `<p class="text-danger">${j.error||'حدث خطأ'}</p>`; return; }
        if(!j.results || j.results.length===0){
          diagResult.innerHTML = `<p class="muted">لا نتائج مطابقة حاليًا.</p>${j.ai_tip?`<p class="muted">💡 ${j.ai_tip}</p>`:''}`;
          return;
        }
        let html = '<div class="table-wrap"><div class="table-header"><span>المرض</span><span>العلاج</span><span>التخصص</span><span>ICD</span><span>نقاط</span></div>';
        j.results.forEach(r=>{
          html += `<div class="table-row"><span>${escapeHtml(r.name)}</span><span>${escapeHtml(r.treatment||'—')}</span><span>${escapeHtml(r.specialty||'—')}</span><span>${escapeHtml(r.icd_code||'—')}</span><span>${escapeHtml(String(r.score))}</span></div>`;
        });
        html += '</div>';
        if(j.ai_tip) html += `<p class="muted" style="margin-top:.6rem">💡 تلميح: ${escapeHtml(j.ai_tip)}</p>`;
        diagResult.innerHTML = html;
      }catch(err){
        diagResult.innerHTML = `<p class="text-danger">خطأ في الاتصال</p>`;
        console.error(err);
      }
    });
  }
  if(clearDiagBtn){
    clearDiagBtn.addEventListener('click', ()=>{ diagInput.value=''; diagResult.innerHTML=''; });
  }

  // -------- بحث أمراض
  const searchBtn = document.getElementById('searchBtn');
  if(searchBtn){
    searchBtn.addEventListener('click', async ()=>{
      const q = document.getElementById('q').value.trim();
      const spec = document.getElementById('spec').value;
      const icd = document.getElementById('icd').value.trim();
      const qs = `?action=search_diseases&q=${encodeURIComponent(q)}&specialty=${encodeURIComponent(spec)}&icd=${encodeURIComponent(icd)}`;
      const rowsWrap = document.getElementById('rows');
      rowsWrap.innerHTML = '<div class="table-row"><span class="muted">جاري البحث...</span><span></span><span></span><span></span><span></span></div>';
      try{
        const res = await fetch(qs);
        const j = await res.json();
        if(!j.ok){ rowsWrap.innerHTML = `<div class="table-row"><span class="text-danger">${j.error||'خطأ'}</span><span></span><span></span><span></span><span></span></div>`; return; }
        rowsWrap.innerHTML = '';
        if(j.results && j.results.length){
          j.results.forEach(r=>{
            const div = document.createElement('div'); div.className='table-row';
            div.innerHTML = `<span>${escapeHtml(r.name)}</span><span>${escapeHtml((r.description||'').slice(0,120))}${r.description && r.description.length>120?'…':''}</span><span>${escapeHtml(r.treatment||'—')}</span><span>${escapeHtml(r.specialty||'—')}</span><span>${escapeHtml(r.icd_code||'—')}</span>`;
            rowsWrap.appendChild(div);
          });
        } else {
          rowsWrap.innerHTML = '<div class="table-row"><span>لا نتائج</span><span></span><span></span><span></span><span></span></div>';
        }
      }catch(e){ rowsWrap.innerHTML = '<div class="table-row"><span class="text-danger">خطأ في الاتصال</span><span></span><span></span><span></span><span></span></div>'; }
    });
  }

  // -------- اشتراك
  window.subscribe = async function(plan){
    const name = document.getElementById('chatName').value.trim();
    const email = document.getElementById('chatEmail').value.trim();
    if(!email){ alert('أدخل بريدك للاشتراك.'); return; }
    try{
      const fd = new FormData(); fd.set('name', name); fd.set('email', email); fd.set('plan', plan);
      const res = await fetch('?action=subscribe', { method:'POST', body: fd });
      const j = await res.json();
      if(j.ok){ alert('تم الاشتراك: الخطة '+j.plan+' — صالح حتى '+j.ends_at); }
      else alert(j.error||'فشل الاشتراك');
    }catch(e){ alert('خطأ في الاتصال بالاشتراك'); }
  }

  // -------- دردشة
  const sendChatBtn = document.getElementById('sendChat');
  if(sendChatBtn){
    sendChatBtn.addEventListener('click', async ()=>{
      const email = document.getElementById('chatEmail').value.trim();
      const msg = document.getElementById('chatMsg').value.trim();
      const out = document.getElementById('chatOut');
      if(!email || !msg){ out.innerHTML = '<p class="text-danger">أدخل بريدًا ورسالة.</p>'; return; }
      out.innerHTML = '<p class="muted">جارٍ الإرسال...</p>';
      try{
        const fd = new FormData(); fd.set('email', email); fd.set('message', msg);
        const res = await fetch('?action=chat_post', { method:'POST', body: fd });
        const j = await res.json();
        if(j.ok){ out.innerHTML = `<p><strong>الرد:</strong> ${escapeHtml(j.reply)}</p>`; }
        else out.innerHTML = `<p class="text-danger">${escapeHtml(j.error||'خطأ')}</p>`;
      }catch(e){ out.innerHTML = '<p class="text-danger">خطأ في الاتصال</p>'; }
    });
  }

  // -------- دعم فني
  const sendTicketBtn = document.getElementById('sendTicket');
  if(sendTicketBtn){
    sendTicketBtn.addEventListener('click', async ()=>{
      const name = document.getElementById('supName').value.trim();
      const email = document.getElementById('supEmail').value.trim();
      const subject = document.getElementById('supSubject').value.trim();
      const body = document.getElementById('supBody').value.trim();
      const out = document.getElementById('supOut');
      if(!email || !body){ out.innerHTML = '<p class="text-danger">أدخل بريدًا ووصفًا للمشكلة.</p>'; return; }
      out.innerHTML = '<p class="muted">جارٍ الإرسال...</p>';
      try{
        const fd = new FormData(); fd.set('name', name); fd.set('email', email); fd.set('subject', subject); fd.set('body', body);
        const res = await fetch('?action=support_ticket', { method:'POST', body: fd });
        const j = await res.json();
        if(j.ok){ out.innerHTML = `<p class="muted">تم إرسال التذكرة (ID: ${j.ticket_id}).</p>`; }
        else out.innerHTML = `<p class="text-danger">${escapeHtml(j.error||'خطأ')}</p>`;
      }catch(e){ out.innerHTML = '<p class="text-danger">خطأ في الاتصال</p>'; }
    });
  }

  // -------- تحميل التخصصات
  async function loadSpecialties(){
    try{
      const res = await fetch('?action=specialties');
      const j = await res.json();
      if(j.ok && j.results){
        const sel=document.getElementById('spec');
        if(sel){
          // clear existing but keep 'جميع التخصصات'
          sel.innerHTML = '<option>جميع التخصصات</option>';
          j.results.forEach(s=>{ const o=document.createElement('option'); o.textContent=s.name; sel.appendChild(o); });
        }
      }
    }catch(e){ /* silent */ }
  }
  loadSpecialties();

  // -------- Map (Leaflet) + البحث عن مستشفيات قريبة
  let map=null, userMarker=null;
  const mapEl = document.getElementById('mapid');
  if(mapEl){
    map = L.map('mapid').setView([26.8206, 30.8025], 6); // مركز مصر
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(map);
    window.hospLayer = L.layerGroup().addTo(map);
  }

  async function findHospitalsNear(lat,lng,km=50){
    const out = document.getElementById('hospOut');
    out.innerHTML = 'جاري البحث...';
    try{
      const qs = `?action=hospitals_near&lat=${encodeURIComponent(lat)}&lng=${encodeURIComponent(lng)}&km=${encodeURIComponent(km)}`;
      const res = await fetch(qs);
      const j = await res.json();
      if(!j.ok){ out.innerHTML = `<p class="text-danger">${escapeHtml(j.error||'خطأ في الحصول على المستشفيات')}</p>`; return; }
      // clear layer
      window.hospLayer.clearLayers();
      if(j.count===0){ out.innerHTML = '<p class="muted">لا مستشفيات ضمن المسافة المحددة.</p>'; return; }
      let html = '<ul>';
      j.results.forEach(r=>{
        html += `<li><strong>${escapeHtml(r.name)}</strong><br/>${escapeHtml(r.address||'')}<br/>${escapeHtml(r.phone||'')}${r.distance_km?` — ${Number(r.distance_km).toFixed(2)} كم`:''}</li>`;
        if(map && r.latitude && r.longitude){
          const m = L.marker([parseFloat(r.latitude), parseFloat(r.longitude)]).bindPopup(`${escapeHtml(r.name)}<br/>${escapeHtml(r.address||'')}`);
          window.hospLayer.addLayer(m);
        }
      });
      html += '</ul>';
      out.innerHTML = html;
      if(map) map.setView([lat,lng], 12);
    }catch(err){
      out.innerHTML = '<p class="text-danger">خطأ في الاتصال بالمستشفيات</p>';
      console.error(err);
    }
  }

  const findBtn = document.getElementById('findHosp');
  if(findBtn){
    findBtn.addEventListener('click', ()=>{
      const km = document.getElementById('km').value || 50;
      if(navigator.geolocation){
        navigator.geolocation.getCurrentPosition(pos=>{
          const lat = pos.coords.latitude, lng = pos.coords.longitude;
          if(map){
            if(userMarker) map.removeLayer(userMarker);
            userMarker = L.marker([lat,lng], {title:'موقعك'}).addTo(map);
          }
          findHospitalsNear(lat,lng,km);
        }, err=>{
          alert('تعذر الحصول على موقعك. افتح مشاركة الموقع وحاول مرة أخرى.');
        }, { enableHighAccuracy: true });
      } else {
        alert('المتصفح لا يدعم تحديد الموقع.');
      }
    });
  }

  // helper
  function escapeHtml(s){
    if(!s) return '';
    return String(s).replace(/[&<>"']/g, function(m){ return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[m]; });
  }

});
