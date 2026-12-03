/* Optima Social Center: the private page.
   One question per screen. The page holds nothing of its own: it asks the site what is true
   when it opens and after every answer, and draws that. Every answer names the version of
   the post that was on screen, so nobody says yes to words they did not see. */
(function(){
  var C = window.optimaSocial || {};
  var view = document.getElementById('view'), topEl = document.getElementById('top'), firmEl = document.getElementById('os-firm');
  if (!view || !topEl || !C.api) return;

  var MONTHS = ['January','February','March','April','May','June','July','August','September','October','November','December'];
  var DAYS = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
  var WORDS = ['No','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve'];
  var TYPES = ['jpg','jpeg','png','gif','webp','heic','pdf','doc','docx'];
  function d(s){ var p = String(s).split('-'); return new Date(+p[0], +p[1]-1, +p[2]); }
  function long(s){ if (!s) return ''; var x = d(s); return DAYS[x.getDay()] + ', ' + MONTHS[x.getMonth()] + ' ' + x.getDate(); }
  function esc(s){ return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
  function join(a){ return a.length<2 ? a.join('') : a.slice(0,-1).join(', ') + ' and ' + a[a.length-1]; }
  function count(n){ return n >= 0 && n < WORDS.length ? WORDS[n] : String(n); }
  function num(n){ return Number(n).toLocaleString('en-US'); }
  function where(p){ return join(p.places || []); }

  var S = null;   // what the site says is true
  var s = { screen:'home', id:null, sub:null, done:0, skipped:{}, last:null, err:false, msg:null, from:'home',
            ask:{ step:1, what:'', files:[], shows:null, when:null, date:'', bad:null }, code:{ sent:false, email:'', err:null } };

  /* ---- talking to the site ---- */
  function call(path, data, files){
    var headers = { 'X-Optima-Social': C.link }, body;
    if (C.nonce) headers['X-WP-Nonce'] = C.nonce;
    if (files && files.length){
      body = new FormData();
      Object.keys(data || {}).forEach(function(k){ body.append(k, data[k] == null ? '' : data[k]); });
      files.forEach(function(f){ body.append('files[]', f, f.name); });
    } else { headers['Content-Type'] = 'application/json'; body = JSON.stringify(data || {}); }
    return fetch(C.api + path, { method:'POST', headers:headers, body:body, credentials:'same-origin', cache:'no-store' })
      .then(function(r){ return r.json().catch(function(){ return { ok:false, why:'down' }; }); })
      .catch(function(){ return { ok:false, why:'down' }; });
  }
  function take(r){ if (r && r.state){ S = r.state; if (firmEl) firmEl.textContent = S.firm; } }
  // Problems that are the same on every screen. True when one was shown.
  function trouble(r){
    if (r.ok) return false;
    if (r.why === 'code'){ s.code.email = r.email || ''; s.screen = 'code'; render(); return true; }
    if (r.why === 'link' || r.why === 'closed'){ gone(); return true; }
    if (r.why === 'preview'){ s.msg = ['warn', 'This is a preview, so that was not saved. An answer only counts from the person\'s own link.']; render(false); return true; }
    if (r.why === 'slow'){ s.msg = ['warn', 'Please wait a few minutes, then try again.']; render(false); return true; }
    if (r.why === 'down' || r.why === 'save' || r.code){ s.msg = ['bad', 'Something went wrong on our side, so nothing was sent. Please try again in a minute.']; render(false); return true; }
    return false;
  }
  function gone(){
    topEl.innerHTML = '<h1 tabindex="-1">This link doesn\'t work any more.</h1><p class="lead">Reply to any email from us and a person at Optima will send you a new link.</p>';
    view.innerHTML = '';
  }
  function busy(btn){ if (btn){ btn.disabled = true; btn.dataset.was = btn.textContent; btn.textContent = 'One moment…'; } }

  /* ---- reading the state ---- */
  function byId(id){ for (var i=0;i<S.posts.length;i++) if (String(S.posts[i].id)===String(id)) return S.posts[i]; return null; }
  function waiting(){ return S.posts.filter(function(p){ return p.see==='waiting'; }).sort(function(a,b){ return (a.by||'9')<(b.by||'9')?-1:1; }); }
  function queue(){ return waiting().filter(function(p){ return !s.skipped[p.id]; }); }
  function cls(p){ return p.see==='first' ? 'waiting' : p.see==='next' ? 'approved' : p.see; }
  function status(p){
    var who = p.mine ? 'You' : 'The firm';
    if (p.see==='waiting') return 'Waiting for your answer';
    if (p.see==='first') return 'Someone else at the firm looks at this one first.';
    if (p.see==='next') return 'You said yes. A partner at the firm looks at it next.';
    if (p.see==='changes') return who + ' asked for a change. We\'re fixing it.';
    if (p.see==='approved') return who + ' said yes.' + (p.date ? ' It goes out ' + long(p.date) + '.' : ' It is ready to go out.');
    if (p.see==='posted') return 'Posted on ' + long(p.out || p.date) + '.';
    return who + ' said not to post this.';
  }

  /* ---- pieces ---- */
  // top(): the night band. back = [label, attribute] or null; eyebrow; headline with one highlighted phrase; lead; extra html; progress bar
  function top(back, eyebrow, plain, gold, lead, extra, bar){
    var h = '';
    if (back) h += '<button class="back" type="button" '+back[1]+'>&lsaquo; '+back[0]+'</button>';
    if (eyebrow) h += '<span class="eyebrow">'+eyebrow+'</span>';
    if (bar) h += bar;
    h += '<h1 tabindex="-1">'+plain+(gold ? ' <span class="g">'+gold+'</span>' : '')+'</h1>';
    if (lead) h += '<p class="lead">'+lead+'</p>';
    return h + (extra || '') + '<!--split-->';
  }
  var HOME = ['Back to the start','data-go="home"'];
  function prog(done, total){ var h = '<div class="prog" role="img" aria-label="'+(done<total ? 'Step '+(done+1)+' of '+total : 'All '+total+' done')+'">'; for (var i=0;i<total;i++) h += '<i class="'+(i<done?'done':i===done?'now':'')+'"></i>'; return h + '</div>'; }
  function tile(p){
    var pics = (p.art || []).filter(function(a){ return a.image; }), others = (p.art || []).filter(function(a){ return !a.image; }), art = '', more = '';
    if (pics.length) art = '<div class="shots">' + pics.map(function(a,i){ return '<img src="'+esc(a.url)+'" alt="'+(i ? 'Picture '+(i+1)+' for this post' : 'The picture for this post')+'">'; }).join('') + '</div>';
    else if (p.sample) art = '<div class="art '+esc(p.shape)+'"><b>'+esc(p.sample)+'</b><span class="eyebrow">Sample picture</span></div>';
    (p.art || []).forEach(function(a){ if (a.video) more += '<p class="hint">This post is a video. The picture is its cover.'+(a.view ? ' <a class="textlink" href="'+esc(a.view)+'" target="_blank" rel="noopener noreferrer">Watch the video</a>' : '')+'</p>'; });
    others.forEach(function(a){ more += '<a class="textlink" href="'+esc(a.url)+'" target="_blank" rel="noopener noreferrer">Open the file that goes with it</a>'; });
    return '<div class="tile"><div class="show'+(art?'':' noart')+'">'+art+'<div class="words"><span class="eyebrow">The words people will read</span><p>'+esc(p.words)+'</p>'+more+'</div></div></div>';
  }
  function goes(p){ var w = where(p); return [w ? 'This goes on '+esc(w) : 'This post goes out', p.date ? 'on '+long(p.date)+'.' : 'soon.']; }
  function answer(p, skip){
    var h = '<section class="panel"><h2>Is this post OK to go out?</h2><div class="btns"><button class="btn gold" type="button" data-act="yes" data-id="'+p.id+'">Yes, post it</button><button class="btn ghost" type="button" data-act="change" data-id="'+p.id+'">No, something needs to change</button><button class="btn ghost" type="button" data-act="dont" data-id="'+p.id+'">Don\'t post this one at all</button></div>';
    if (p.second) h += '<p class="hint">After you say yes, a partner at the firm also looks at it.</p>';
    if (skip) h += '<button class="textlink" type="button" data-act="skip" data-id="'+p.id+'">Skip this one for now. I\'ll decide later.</button>';
    return h + '</section>';
  }
  function stop(step, n, name, say, go, here){
    return '<button class="stop'+(here?' here':'')+'" type="button" data-go="'+go+'"><span class="eyebrow">Step '+step+'</span><span class="n">'+n+'</span><b>'+name+'</b><span class="d">'+say+'</span></button>';
  }

  /* ---- screens ---- */
  function home(){
    var w = waiting(), h, n = function(see){ return S.posts.filter(function(p){ return p.see===see; }).length; };
    var others = n('first') + n('next'), month = S.today.slice(0,7);
    var out = S.posts.filter(function(p){ return p.see==='posted' && (p.out || p.date || '').slice(0,7)===month; }).length;
    var today = 'Today is ' + long(S.today);
    if (w.length) h = top(null, today, (w.length===1 ? 'One new post is' : count(w.length)+' new posts are'), 'waiting for you.', 'We can\'t post ' + (w.length===1?'it':'them') + ' until you say yes.' + (w[0].by ? ' Please look by ' + long(w[0].by) + '.' : '') + ' It takes about two minutes.', '<button class="btn gold" type="button" data-go="review">Start here: look at the ' + (w.length===1?'post':'posts') + '</button>');
    else h = top(null, today, 'You\'re all', 'caught up.', 'Nothing needs you today. Below is where every post stands.');
    h += '<div class="group"><h2>Where your posts stand today</h2><p class="hint">Every post takes the same four steps. The number is how many posts are at that step.</p><div class="path">';
    h += stop(1, S.writing, 'We\'re writing', 'We show you each one before it goes out.', 'requests');
    h += stop(2, w.length, 'Waiting for your yes', (w.length ? 'Your turn. Press here to look.' : 'Nothing needs you right now.') + (others ? ' ' + count(others) + ' more ' + (others===1?'is':'are') + ' with someone else at the firm.' : ''), w.length ? 'review' : 'everything', w.length>0);
    h += stop(3, n('approved'), 'Ready to go out', 'The firm said yes. We post on the day.', 'everything');
    h += stop(4, out, 'Posted this month', 'Already out for people to see.', 'everything');
    h += '</div></div><!--main-->';
    var up = S.posts.filter(function(p){ return p.see!=='posted' && p.see!=='declined'; }).sort(function(a,b){ return (a.date||'9')<(b.date||'9')?-1:1; }).slice(0,4);
    h += '<div class="group"><h2>What\'s going out next</h2><div class="ledger">';
    up.forEach(function(p){ var x = p.date ? d(p.date) : null; h += '<button class="row dated" type="button" data-act="open" data-id="'+p.id+'"><time'+(x?' datetime="'+esc(p.date)+'"':'')+'>'+(x ? '<span>'+DAYS[x.getDay()].slice(0,3)+'</span>'+MONTHS[x.getMonth()].slice(0,3)+' '+x.getDate() : '<span>Day</span>Soon')+'</time><b>'+esc(p.title)+'</b>'+(where(p) ? '<span>On '+esc(where(p))+'</span>' : '')+'<span class="st '+cls(p)+'">'+esc(status(p))+'</span></button>'; });
    h += '<button class="row" type="button" data-go="everything"><b>See every post</b><span>Everything coming up, and everything already posted.</span></button></div></div><!--side-->';
    h += '<div class="tile"><h2>Want us to post about something?</h2><p>A new hire, an award, an event, new hours. Tell us in a sentence and we\'ll write it.</p><button class="btn '+(w.length?'line':'main')+'" type="button" data-go="ask">Ask for a post</button></div>';
    h += '<div class="group"><h2>Other things you can do</h2><div class="ledger">';
    h += '<button class="row" type="button" data-go="requests"><b>Check on something you asked for</b><span>See where each request stands.</span></button>';
    h += '<button class="row" type="button" data-go="results"><b>See how last month\'s posts did</b><span>How many people saw each one.</span></button>';
    return h + '</div></div>';
  }

  function review(){
    if (s.sub==='answered') return answered();
    var q = queue();
    if (!q.length) return finished();
    var cur = s.id && byId(s.id), p = cur && cur.see==='waiting' ? cur : q[0]; s.id = p.id;
    var n = 'Post ' + (s.done+1) + ' of ' + (s.done+q.length), bar = prog(s.done, s.done+q.length), h;
    if (s.sub==='change') {
      h = top(HOME, n, 'What should', 'we change?', null, null, bar) + tile(p) + '<!--side--><div><label class="q" for="note">Type it here, in your own words.</label><textarea id="note"></textarea><p class="hint" style="margin-top:8px">For example: "Use a different picture" or "Say December 26, not December 28."</p></div>';
      if (s.err) h += '<div class="note bad" role="alert"><b>Please type what to change,</b> even a few words, so we fix the right thing.</div>';
      return h + '<label class="filebtn"><input type="file" id="note-file" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.heic,.pdf,.doc,.docx"><span>Add a picture or file (you can skip this)</span></label><div class="btns"><button class="btn main" type="button" data-act="send-change" data-id="'+p.id+'">Send this to Optima</button><button class="btn line" type="button" data-act="cancel">Go back</button></div>';
    }
    if (s.sub==='dont') {
      h = top(HOME, n, 'Are you sure you don\'t want', 'this post to go out?', null, null, bar) + tile(p) + '<!--side--><div><label class="q" for="note">You can tell us why. You can also leave this empty.</label><textarea id="note"></textarea></div>';
      return h + '<div class="btns"><button class="btn main" type="button" data-act="send-dont" data-id="'+p.id+'">Yes, don\'t post it</button><button class="btn line" type="button" data-act="cancel">Go back</button></div>';
    }
    var g = goes(p);
    return top(HOME, n, g[0], g[1], null, null, bar) + tile(p) + '<!--side-->' + answer(p, true);
  }
  function answered(){
    var L = s.last, k = L.kind, left = queue().length, h = '', bar = s.from==='review' ? prog(s.done, s.done+left) : null, t = '<b>"'+esc(L.title)+'"</b>';
    if (k==='yes') h = top(null, 'Done', 'Thank you.', 'You said yes.', null, null, bar) + '<div class="note good">'+(L.second ? t+' has your yes. A partner at the firm looks at it next.' : t+(L.date ? ' will go out on '+long(L.date)+'.' : ' is ready to go out.'))+'</div>';
    if (k==='change') h = top(null, 'Done', 'We got', 'your change.', null, null, bar) + '<div class="note warn">'+t+' will not go out yet. We\'ll fix it and show you the new one here. We\'ll email you when it\'s ready.</div>';
    if (k==='dont') h = top(null, 'Done', 'OK.', 'We won\'t post it.', null, null, bar) + '<div class="note">'+t+' will not go out.</div>';
    if (L.bad) h += '<div class="note bad" role="alert">We got your note, but could not take '+esc(L.bad)+'. A file has to be a picture, a PDF or a Word file, and no bigger than '+S.max_mb+' MB.</div>';
    h += '<div class="btns">';
    if (s.from==='review') h += left ? '<button class="btn main" type="button" data-act="next">Look at the next post (' + left + ' left)</button>' : '<button class="btn main" type="button" data-act="next">Finish</button>';
    else h += '<button class="btn main" type="button" data-go="everything">Back to every post</button>';
    return h + '<button class="btn line" type="button" data-act="undo" data-id="'+L.id+'">I made a mistake. Undo that.</button></div>';
  }
  function finished(){
    var sk = waiting().length, h = top(null, null, 'You\'re all done.', 'Thank you.');
    return h + (sk ? '<div class="note warn">You skipped ' + (sk===1?'1 post. It is':sk+' posts. They are') + ' still waiting, and can\'t go out until you answer.</div><div class="btns"><button class="btn main" type="button" data-act="unskip">Look at ' + (sk===1?'it':'them') + ' now</button><button class="btn line" type="button" data-go="home">Back to the start</button></div>'
            : '<div class="note good">Nothing else is waiting for you. You can close this page, or pick one of these.</div><div class="tile"><h2>What would you like to do next?</h2><div class="btns"><button class="btn main" type="button" data-go="ask">Ask for a post</button><button class="btn line" type="button" data-go="everything">See every post</button><button class="btn line" type="button" data-go="home">Back to the start</button></div></div>');
  }

  function everything(){
    if (s.id && s.sub==='one' && byId(s.id)) return onePost();
    var G = [['Waiting for you', ['waiting']], ['Coming up', ['approved','changes','first','next']], ['Already posted', ['posted']], ['Not posting', ['declined']]];
    var h = top(HOME, null, 'Every post we\'re', 'working on for you.', 'Press any post to read it.') + '<!--grid-->', any = false;
    G.forEach(function(g){
      var l = S.posts.filter(function(p){ return g[1].indexOf(p.see) > -1; }).sort(function(a,b){ var x = a.out||a.date||'9', y = b.out||b.date||'9'; return g[0]==='Already posted' ? (x<y?1:-1) : (x<y?-1:1); }); if (!l.length) return;
      any = true;
      h += '<div class="group"><h2>'+g[0]+'</h2><div class="ledger">';
      l.forEach(function(p){ var day = long(p.see==='posted' ? (p.out||p.date) : p.date), on = where(p); h += '<button class="row" type="button" data-act="open" data-id="'+p.id+'"><b>'+esc(p.title)+'</b><span>'+esc([day, on ? 'on '+on : ''].filter(Boolean).join(', '))+'</span><span class="st '+cls(p)+'">'+esc(status(p))+'</span></button>'; });
      h += '</div></div>';
    });
    if (!any) h += '<div class="note">There are no posts to show yet. When we have one ready, we\'ll email you.</div>';
    return h;
  }
  function onePost(){
    var p = byId(s.id), g = goes(p), h = top(['Back to every post','data-go="everything"'], null, g[0], g[1]) + tile(p) + '<!--side-->';
    if (p.see==='waiting') return h + answer(p, false);
    if (p.see==='first') return h + '<div class="note"><b>Someone else at the firm looks at this one first.</b> We\'ll email you when it\'s your turn.</div>';
    h += '<div class="note '+(p.see==='changes'?'warn':p.see==='declined'?'':'good')+'"><b>'+esc(status(p))+'</b></div>';
    if (p.note) h += '<div class="note"><b>'+(p.mine?'What you told us:':'What the firm told us:')+'</b> '+esc(p.note)+'</div>';
    if (p.undo) h += '<div class="btns"><button class="btn line" type="button" data-act="undo" data-id="'+p.id+'">Change my answer</button></div>';
    return h;
  }

  var STEPBACK = ['Back one step','data-act="ask-back"'];
  function whenSay(a){ return { soon:'As soon as it\'s ready', pick:'Optima picks the day', day: a.date ? long(a.date) : 'On a certain day' }[a.when] || ''; }
  function soFar(){
    var a = s.ask, none = '<span class="none">Not answered yet</span>';
    return '<!--side--><div class="group deskonly"><h2>Your request so far</h2><div class="sum"><div><span class="eyebrow">1. What to post about</span>'+(a.what.trim() ? '<span>'+esc(a.what)+'</span>' : none)+'</div><div><span class="eyebrow">2. Pictures or files</span>'+(a.files.length ? '<span>'+esc(a.files.map(function(f){ return f.name; }).join(', '))+'</span>' : a.step>2 ? '<span>None</span>' : none)+'</div><div><span class="eyebrow">3. When</span>'+(a.when ? '<span>'+esc(whenSay(a))+'</span>' : none)+'</div></div><p class="hint">You can go back and change any answer before you send it.</p></div>';
  }
  function ask(){
    var a = s.ask, h = '';
    if (a.step==='sent') return top(null, 'Sent', 'We got it.', 'Thank you.', null, null, prog(4,4)) + '<div class="note good">We\'ll write the post and show it to you here before anything goes out. We\'ll email you when it\'s ready to look at.</div><div class="btns"><button class="btn main" type="button" data-go="home">Back to the start</button><button class="btn line" type="button" data-act="ask-again">Ask for another post</button></div>';
    if (a.step===1) {
      h = top(HOME, 'Question 1 of 3', 'What would you like us', 'to post about?', null, null, prog(0,4)) + '<div><label class="q" for="what">Tell us in a sentence or two. We\'ll do the writing.</label><textarea id="what">'+esc(a.what)+'</textarea></div><div><p class="hint" style="margin-bottom:10px">Or press one to get started:</p><div class="ideas">';
      ['We hired someone new','We won an award','We have an event coming up','Our hours are changing','We did something in the community'].forEach(function(x){ h += '<button type="button" data-idea="'+esc(x)+'">'+x+'</button>'; });
      h += '</div></div>';
      if (s.err) h += '<div class="note bad" role="alert"><b>Please type a few words</b> about what you\'d like us to post.</div>';
      return h + '<div class="btns"><button class="btn main" type="button" data-act="ask-next">Next</button></div>' + soFar();
    }
    if (a.step===2) {
      h = top(STEPBACK, 'Question 2 of 3', 'Do you have a picture or file', 'to go with it?', 'A photo, a logo, a flyer. If you don\'t have one, that\'s fine.', null, prog(1,4));
      h += '<label class="filebtn"><input type="file" id="ask-file" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.heic,.pdf,.doc,.docx"><span>'+(a.files.length?'Add another picture or file':'Add a picture or file')+'</span></label>';
      if (a.bad) h += '<div class="note bad" role="alert"><b>We could not take '+esc(a.bad)+'.</b> A file has to be a picture, a PDF or a Word file, and no bigger than '+S.max_mb+' MB.</div>';
      if (a.files.length) {
        h += '<ul class="files">'; a.files.forEach(function(f,i){ h += '<li><span>'+esc(f.name)+'</span><button class="textlink" type="button" data-act="rm-file" data-i="'+i+'" style="padding:0 6px">Remove</button></li>'; }); h += '</ul>';
        h += '<p class="hint">By adding a file, you\'re telling us the firm is allowed to use it.</p>';
        h += '<div><p class="q">Is one of the firm\'s clients in any of these?</p><div class="btns">';
        [['no','No'],['ok','Yes, and they said in writing that it\'s OK'],['unsure','Yes, and I\'m not sure they said OK']].forEach(function(o){ h += '<button class="btn line pick" type="button" data-act="shows" data-v="'+o[0]+'" aria-pressed="'+(a.shows===o[0])+'">'+o[1]+'</button>'; });
        h += '</div></div>';
        if (a.shows==='unsure') h += '<div class="note">That\'s fine. Send it. We won\'t use it until we\'ve checked with you.</div>';
        if (s.err) h += '<div class="note bad" role="alert"><b>Please press one of the three answers above</b> so we know how to handle the pictures.</div>';
      }
      return h + '<div class="btns"><button class="btn main" type="button" data-act="ask-next">'+(a.files.length?'Next':'I don\'t have one. Next')+'</button></div>' + soFar();
    }
    if (a.step===3) {
      h = top(STEPBACK, 'Question 3 of 3', 'When should', 'it go out?', null, null, prog(2,4)) + '<div class="btns">';
      [['soon','As soon as it\'s ready'],['day','On a certain day'],['pick','I\'m not sure. Optima can pick.']].forEach(function(o){ h += '<button class="btn line pick" type="button" data-act="when" data-v="'+o[0]+'" aria-pressed="'+(a.when===o[0])+'">'+o[1]+'</button>'; });
      h += '</div>';
      if (a.when==='day') h += '<div><label class="q" for="date">Which day?</label><input type="date" id="date" min="'+esc(tomorrow())+'" value="'+esc(a.date)+'"></div>';
      if (s.err) h += '<div class="note bad" role="alert"><b>'+(a.when==='day'?'Please choose the day.':'Please press one of the three answers above.')+'</b></div>';
      return h + '<div class="btns"><button class="btn main" type="button" data-act="ask-next">Next</button></div>' + soFar();
    }
    h = top(STEPBACK, 'Last step: check it', 'Here is what you\'re sending us.', 'Does it look right?', null, null, prog(3,4)) + '<div class="sum"><div><span class="eyebrow">What to post about</span><span>'+esc(a.what)+'</span></div><div><span class="eyebrow">Pictures or files</span><span>'+(a.files.length ? esc(a.files.map(function(f){ return f.name; }).join(', ')) : 'None')+'</span></div><div><span class="eyebrow">When</span><span>'+esc(whenSay(a))+'</span></div></div>';
    return h + '<div class="btns"><button class="btn main" type="button" data-act="ask-send">Yes, send it to Optima</button><button class="btn line" type="button" data-act="ask-first">No, I want to change something</button></div>';
  }
  function tomorrow(){ var x = d(S.today); x.setDate(x.getDate()+1); return x.getFullYear()+'-'+('0'+(x.getMonth()+1)).slice(-2)+'-'+('0'+x.getDate()).slice(-2); }

  function reqs(){
    var h = top(HOME, null, 'Things you', 'asked us for.') + '<!--grid-->';
    if (!S.requests.length) h += '<div class="note">Nothing yet. When you ask us for a post, you can follow it here.</div>';
    S.requests.forEach(function(r){
      var p = r.post && byId(r.post), say = p ? status(p) : (r.say || (r.state==='new' ? 'We got it. We\'ll start on it soon.' : r.state==='working' ? 'We\'re working on it. We\'ll show it to you here before it goes out.' : 'This one is closed.')), c = p ? cls(p) : (r.state==='closed' ? 'declined' : 'waiting');
      h += '<div class="tile"><h2>'+esc(r.title)+'</h2><p class="st '+c+'">'+esc(say)+'</p>';
      if (r.held) h += '<div class="note">We\'re holding the pictures you sent until we\'ve checked with you about the client in them.</div>';
      if (r.asked) h += '<div class="note good">You asked us about this. We\'ll answer by email.</div>';
      else if (String(s.sub)===String(r.id)) h += '<div><label class="q" for="about">What would you like to know?</label><textarea id="about"></textarea></div>'+(s.err ? '<div class="note bad" role="alert"><b>Please type your question.</b></div>' : '')+'<div class="btns"><button class="btn main" type="button" data-act="about-send" data-id="'+r.id+'">Send my question to Optima</button><button class="btn line" type="button" data-act="about-cancel">Never mind</button></div>';
      else {
        h += '<div class="btns">';
        if (p && p.see==='waiting') h += '<button class="btn main" type="button" data-act="open" data-id="'+p.id+'">Look at it</button>';
        if (r.state!=='closed' && (!p || p.see!=='posted')) h += '<button class="btn line" type="button" data-act="about" data-id="'+r.id+'">Ask us about this one</button>';
        h += '</div>';
      }
      h += '</div>';
    });
    return h + '<div class="btns"><button class="btn line" type="button" data-go="ask">Ask for a new post</button></div>';
  }
  function results(){
    var R = S.results, t = R.rows[0], posts = R.out===1 ? 'One post' : count(R.out)+' posts', lead, h;
    if (!R.out) lead = 'No posts went out in '+R.month+'. This page fills in after the first full month.';
    else if (!t) lead = posts+' went out for the firm. The networks have not sent us their counts yet.';
    else lead = posts+' went out for the firm. The one the most people saw was "'+esc(t.title)+'" on '+esc(t.place)+'. '+num(t.n)+' '+(t.unit==='views'?'views':'people saw it')+'.';
    h = top(HOME, R.month+' '+R.year, 'How '+R.month+'\'s', 'posts did.', lead);
    var g = R.google ? '<p class="hint">'+(R.google===1 ? 'One'+(t?' more':'')+' post' : count(R.google)+(t?' more':'')+' posts')+' went on your Google listing. Google does not count how many people see those.</p>' : '';
    var src = '<p class="src">'+(S.sample ? 'Sample numbers · ' : '')+'Each network\'s own count · '+esc(R.from)+' to '+esc(R.to)+'</p>';
    if (t) {
      h += '<div class="tile"><h2>How many people saw each post</h2><div class="bars">';
      R.rows.forEach(function(r,i){ h += '<div class="barrow"><span class="name">'+esc(r.title)+'<small>'+esc(r.place)+'</small></span><div class="track"><i class="'+(i===0?'top':'')+'" style="width:'+Math.max(2, Math.round(r.n/t.n*100))+'%"></i><span class="n">'+num(r.n)+(r.unit==='views'?' views':'')+'</span></div></div>'; });
      h += '</div>'+g+src+'</div><!--side--><div class="short"><span class="eyebrow">The one most people saw</span><p>"'+esc(t.title)+'", on '+esc(t.place)+'. '+num(t.n)+' '+(t.unit==='views'?'views':'people saw it')+'.</p></div>';
    } else {
      h += '<div class="tile"><h2>Nothing to count yet</h2><p>When posts have gone out and the networks have counted who saw them, each post shows here with its number.</p>'+g+src+'</div><!--side-->';
    }
    if (R.recon) h += '<div class="tile"><h2>Want the full picture?</h2><p>Recon shows calls, cases and where they came from.</p><a class="btn line" href="'+esc(R.recon)+'" target="_blank" rel="noopener noreferrer">Open Recon</a></div>';
    return h + '<div class="tile"><h2>Want another one like '+(t?'it':'these')+'?</h2><p>Tell us what to post about and we\'ll write it.</p><button class="btn line" type="button" data-go="ask">Ask for a post</button></div>';
  }
  function code(){
    var c = s.code, h = top(null, 'One quick check', 'Let\'s make sure', 'it\'s you.', 'This is the first time your link has been opened on this phone or computer. We\'ll email a code to '+esc(c.email)+'. You only do this once here.');
    if (!c.sent) return h + '<div class="btns"><button class="btn main" type="button" data-act="code-send">Email me the code</button></div>'+(c.err ? '<div class="note bad" role="alert">'+c.err+'</div>' : '');
    h += '<div class="note good">We sent it. It can take a minute to arrive.</div><div><label class="q" for="code">Type the 6 numbers from the email.</label><input class="code" id="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="7"></div>';
    if (c.err) h += '<div class="note bad" role="alert">'+c.err+'</div>';
    return h + '<div class="btns"><button class="btn main" type="button" data-act="code-check">Continue</button></div><button class="textlink" type="button" data-act="code-send">Send me a new code</button>';
  }

  var SCREENS = { home:home, review:review, ask:ask, everything:everything, requests:reqs, results:results };
  function render(focus){
    var fn = s.screen==='code' ? code : (SCREENS[s.screen] || home);
    var parts = fn().split('<!--split-->');
    var body = parts[1] || '', lead = '', i = body.indexOf('<!--main-->');
    if (i > -1){ lead = body.slice(0, i); body = body.slice(i + 11); }
    var j = body.indexOf('<!--side-->'), grid = body.indexOf('<!--grid-->') === 0, flag = '';
    if (S && S.preview) flag = '<div class="note warn">'+(S.can ? '<b>Sample firm.</b> Press anything. Nothing here reaches a real firm.' : '<b>Preview.</b> You are signed in as Optima, so nothing you press is saved.')+'</div>';
    if (s.msg){ flag += '<div class="note '+s.msg[0]+'" role="alert">'+esc(s.msg[1])+'</div>'; s.msg = null; }
    topEl.innerHTML = parts[0];
    view.innerHTML = flag + lead + (j > -1 ? '<div class="duo"><div class="col">' + body.slice(0, j) + '</div><div class="col side">' + body.slice(j + 11) + '</div></div>' : '<div class="col ' + (grid ? 'grid2' : 'narrow') + '">' + body + '</div>');
    if (focus !== false) { window.scrollTo(0,0); var h1 = topEl.querySelector('h1'); if (h1) h1.focus({ preventScroll:true }); }
    wireFiles();
  }
  function fits(f){ var ext = (f.name.split('.').pop() || '').toLowerCase(); return TYPES.indexOf(ext) > -1 && f.size <= S.max_mb * 1048576; }
  function wireFiles(){
    var f = document.getElementById('ask-file');
    if (f) f.addEventListener('change', function(){ keep(); var bad = []; [].slice.call(f.files).forEach(function(x){ if (!fits(x)) bad.push(x.name); else if (s.ask.files.length < 6) s.ask.files.push(x); }); s.ask.bad = bad.length ? bad.join(', ') : null; s.err = false; render(false); });
    var n = document.getElementById('note-file');
    if (n) n.addEventListener('change', function(){ var sp = n.parentNode.querySelector('span'); sp.textContent = n.files.length ? 'Added: ' + [].map.call(n.files, function(x){ return x.name; }).join(', ') : 'Add a picture or file (you can skip this)'; });
  }
  function keep(){ var w = document.getElementById('what'); if (w) s.ask.what = w.value; var dt = document.getElementById('date'); if (dt) s.ask.date = dt.value; }
  function fresh(){ return { step:1, what:'', files:[], shows:null, when:null, date:'', bad:null }; }
  function go(screen){
    s.screen = screen; s.sub = null; s.err = false;
    if (screen==='review'){ s.done = 0; s.skipped = {}; s.id = null; s.from = 'review'; }
    if (screen==='ask' && s.ask.step==='sent') s.ask = fresh();
    if (location.hash !== '#'+screen) history.replaceState(null, '', '#'+screen);
    render();
  }
  function showErr(){ var al = view.querySelector('[role=alert]'); if (al) al.scrollIntoView({ block:'center' }); }

  // Send an answer, then show its own screen.
  function settle(btn, p, kind, note, files){
    busy(btn);
    call('answer', { post:p.id, kind:kind, note:note || '', v:p.v }, files).then(function(r){
      take(r);
      if (trouble(r)) return;
      if (!r.ok){
        s.sub = null; s.err = false;
        s.msg = r.why==='changed' ? ['warn', 'This post changed while you were looking at it. Here is the new one. Please look again.'] : ['warn', 'This post was already answered, so nothing changed. Here is where it stands now.'];
        if (r.why!=='changed' || !byId(p.id) || byId(p.id).see!=='waiting'){ s.screen = 'everything'; s.sub = byId(p.id) ? 'one' : null; s.id = p.id; }
        render(); return;
      }
      var bad = r.bad ? Object.keys(r.bad).join(', ') : '';
      s.last = { id:p.id, kind:kind, title:p.title, date:p.date, second:p.second, bad:bad };
      if (s.from==='review') s.done++;
      s.sub = 'answered'; s.err = false; s.screen = 'review';
      render();
    });
  }

  document.addEventListener('click', function(ev){
    var t = ev.target.closest('[data-go],[data-act],[data-idea]'); if (!t || t.disabled) return;
    if (!S && String(t.dataset.act || '').indexOf('code') !== 0) return;
    if (t.dataset.go){ go(t.dataset.go); return; }
    if (t.dataset.idea){ var w = document.getElementById('what'); w.value = t.dataset.idea + '. '; w.focus(); s.ask.what = w.value; return; }
    var a = t.dataset.act, p = t.dataset.id && S && byId(t.dataset.id), A = s.ask, focus = true, el;
    if (a==='code-send'){ busy(t); call('code/send', {}).then(function(r){ if (r.ok){ s.code.sent = true; s.code.err = null; if (r.email) s.code.email = r.email; } else if (r.why==='link' || r.why==='closed'){ gone(); return; } else s.code.err = r.why==='slow' ? 'Please wait a few minutes before asking for another code.' : 'We could not send the email. Please try again in a minute.'; render(false); var c = document.getElementById('code'); if (c) c.focus(); }); return; }
    if (a==='code-check'){ el = document.getElementById('code'); busy(t); call('code/check', { code: el ? el.value : '' }).then(function(r){ if (r.ok){ start(); return; } s.code.err = r.why==='wrong' ? 'That code isn\'t right. Check the email and try again.' : 'That code has run out. Press "Send me a new code".'; render(false); }); return; }
    if (!S) return;
    if (a==='yes'){ if (s.screen!=='review') s.from = 'everything'; settle(t, p, 'yes'); return; }
    if (a==='send-change'){ el = document.getElementById('note'); var v = el.value.trim(); if (!v){ s.err = true; render(false); showErr(); document.getElementById('note').focus({ preventScroll:true }); return; } var nf = document.getElementById('note-file'); settle(t, p, 'change', v, nf ? [].slice.call(nf.files).filter(fits).slice(0,3) : []); return; }
    if (a==='send-dont'){ settle(t, p, 'dont', document.getElementById('note').value.trim()); return; }
    if (a==='undo'){
      busy(t);
      call('answer', { post:t.dataset.id, kind:'undo' }).then(function(r){
        take(r); if (trouble(r)) return;
        if (!r.ok){ s.msg = ['warn', r.why==='later' ? 'Someone else at the firm has already answered after you, so this can\'t be undone here. Reply to any email from us and we\'ll help.' : 'This can\'t be undone any more. Reply to any email from us and we\'ll help.']; s.screen = 'everything'; s.sub = byId(t.dataset.id) ? 'one' : null; s.id = t.dataset.id; render(); return; }
        if (s.last && String(s.last.id)===String(t.dataset.id) && s.from==='review' && s.sub==='answered') s.done = Math.max(0, s.done-1);
        delete s.skipped[t.dataset.id]; s.screen = 'review'; s.sub = null; s.id = t.dataset.id;
        if (s.from!=='review'){ s.from = 'review'; s.done = 0; }
        render();
      });
      return;
    }
    if (a==='ask-send'){
      busy(t);
      call('request', { what:A.what, when:A.when, date:A.when==='day' ? A.date : '', shows:A.files.length ? A.shows : '' }, A.files).then(function(r){
        take(r); if (trouble(r)) return;
        if (!r.ok){
          if (r.why==='files'){ var names = Object.keys(r.bad || {}); A.files = A.files.filter(function(f){ return names.indexOf(f.name) < 0; }); A.bad = names.join(', '); if (!A.files.length) A.shows = null; A.step = 2; }
          else if (r.why==='shows'){ A.step = 2; s.err = true; }
          else { A.step = 1; s.err = true; }
          render(); showErr(); return;
        }
        A.step = 'sent'; A.files = []; render();
      });
      return;
    }
    if (a==='about-send'){
      el = document.getElementById('about'); if (!el.value.trim()){ s.err = true; render(false); showErr(); return; }
      busy(t);
      call('ask', { request:t.dataset.id, text:el.value.trim() }).then(function(r){ take(r); if (trouble(r)) return; s.sub = null; s.err = false; render(false); });
      return;
    }
    if (a==='change' || a==='dont'){ if (s.screen!=='review'){ s.from = 'everything'; s.screen = 'review'; } s.id = p.id; s.sub = a; s.err = false; }
    else if (a==='cancel'){ s.sub = null; s.err = false; if (s.from==='everything'){ s.screen = 'everything'; s.sub = 'one'; } }
    else if (a==='skip'){ s.skipped[p.id] = true; s.id = null; }
    else if (a==='unskip'){ s.skipped = {}; s.id = null; s.sub = null; }
    else if (a==='next'){ s.sub = null; s.id = null; }
    else if (a==='open'){ s.screen = 'everything'; s.sub = 'one'; s.id = t.dataset.id; s.from = 'everything'; }
    else if (a==='ask-next'){
      keep(); A.bad = null;
      if (A.step===1){ if (!A.what.trim()){ s.err = true; focus = false; } else { s.err = false; A.step = 2; } }
      else if (A.step===2){ if (A.files.length && !A.shows){ s.err = true; focus = false; } else { s.err = false; A.step = 3; } }
      else if (A.step===3){ if (!A.when || (A.when==='day' && !A.date)){ s.err = true; focus = false; } else { s.err = false; A.step = 4; } }
    }
    else if (a==='ask-back'){ keep(); s.err = false; A.bad = null; A.step = Math.max(1, A.step-1); }
    else if (a==='ask-first'){ s.err = false; A.step = 1; }
    else if (a==='rm-file'){ A.files.splice(+t.dataset.i,1); if (!A.files.length) A.shows = null; focus = false; }
    else if (a==='shows'){ A.shows = t.dataset.v; s.err = false; focus = false; }
    else if (a==='when'){ keep(); A.when = t.dataset.v; s.err = false; focus = false; }
    else if (a==='ask-again'){ s.ask = fresh(); }
    else if (a==='about'){ s.sub = t.dataset.id; s.err = false; focus = false; }
    else if (a==='about-cancel'){ s.sub = null; s.err = false; focus = false; }
    else if (a==='retry'){ start(); return; }
    render(focus);
    if (s.err) showErr();
    if (a==='about'){ var ab = document.getElementById('about'); if (ab) ab.focus(); }
  });
  window.addEventListener('hashchange', function(){ var h = location.hash.slice(1); if (S && SCREENS[h] && h!==s.screen) go(h); });

  function start(){
    call('state', {}).then(function(r){
      take(r);
      if (!r.ok){
        if (r.why==='code'){ s.code.email = r.email || ''; s.screen = 'code'; render(); return; }
        if (r.why==='link' || r.why==='closed'){ gone(); return; }
        topEl.innerHTML = '<h1 tabindex="-1">We couldn\'t open your page.</h1><p class="lead">Nothing is wrong on your side. Please try again in a minute.</p>';
        view.innerHTML = '<div class="col narrow"><div class="btns"><button class="btn main" type="button" id="os-retry">Try again</button></div></div>';
        document.getElementById('os-retry').addEventListener('click', function(){ this.disabled = true; start(); });
        return;
      }
      var first = location.hash.slice(1); s.screen = SCREENS[first] ? first : 'home'; if (s.screen==='review') s.from = 'review';
      render(false);
    });
  }
  start();
})();
