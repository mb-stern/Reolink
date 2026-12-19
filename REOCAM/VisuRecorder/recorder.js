(() => {
  const extension=!!globalThis.chrome?.runtime?.id;
  const host=document.createElement('div');
  if (extension) {
    if (document.getElementById('reolink-visu-recorder')) return;
    host.id='reolink-visu-recorder';
    host.style.cssText='position:fixed;z-index:2147483647;right:12px;bottom:12px;width:min(500px,95vw);max-height:95vh;overflow:auto;border-radius:12px;box-shadow:0 6px 35px #0006;';
  }
  const root=host.attachShadow({mode:'closed'});
  root.innerHTML=`<style>
:host{display:block;margin:0;color-scheme:light dark;font:15px/1.5 system-ui;background:Canvas;color:CanvasText}
main{background:Canvas;color:CanvasText;max-width:780px;margin:auto;padding:1rem}
header,nav{display:flex;align-items:center;flex-wrap:wrap;gap:.6rem}
header{justify-content:space-between;margin-bottom:.8rem}
h1{font-size:1.2rem;margin:0}
button{padding:.6rem .9rem;background:#235b7c;color:white;border:0;border-radius:.45rem;cursor:pointer;font:inherit}
button:disabled{opacity:.42;cursor:default}
#start{background:#08765d}#stop,#badge.recording{background:#b32739}
section{position:relative;background:#101b28;border-radius:.7rem;overflow:hidden;margin-bottom:1rem}
video{width:100%;max-height:60vh;background:#101b28;vertical-align:middle}
#preview{object-fit:contain;aspect-ratio:16/9}
#badge{position:absolute;left:.8rem;top:.8rem;color:white;background:#244562;padding:.25rem .7rem;border-radius:1rem;font-variant-numeric:tabular-nums}
#hint{position:absolute;inset:0;display:grid;place-content:center;text-align:center;color:#e1efff;padding:1rem}
[hidden]{display:none!important}
output{display:block;margin:.6rem 0;overflow-wrap:anywhere}
#path{font-size:.9rem;opacity:.85}
</style>
<main>
<header><h1>Video am Visu-PC</h1><button id="close" hidden>Schliessen</button></header>
<section>
<video id="preview" muted autoplay playsinline></video>
<div id="hint">Livebild wird geladen …</div>
<span id="badge">Symcon</span>
</section>
<nav>
<button id="choose" hidden>Stream auswählen</button>
<button id="folder" hidden>Zielordner wählen</button>
<button id="start" disabled>● Start</button>
<button id="stop" disabled>■ Stopp</button>
</nav>
<output id="path"></output>
<output id="info" role="status">WebM · Speicherung auf diesem PC</output>
<div id="download"></div>

</main>
`;
  document.body.append(host);
  const el=id=>root.getElementById(id);
  const video=el('preview'), choose=el('choose'), hint=el('hint'), mediaId='__MEDIA_ID__';
  const info=el('info'), badge=el('badge'), folder=el('folder'), start=el('start'), stop=el('stop');
  const supported=!!(window.MediaStream && window.MediaRecorder?.isTypeSupported('video/webm'));
  let directory, recorder, timer, lastUrl, busy=false, live=false, mode='Symcon';
  function render() {
    el('close').disabled=choose.disabled=folder.disabled=busy;
    start.disabled=busy || !live || !supported;
    stop.disabled=recorder?.state!=='recording';
    if (stop.disabled) {
      clearInterval(timer);
      badge.className='';
      badge.textContent=live?mode:'Symcon';
    }
  }
  function stopRecording() {
    if (recorder?.state==='recording') recorder.stop();
    render();
  }
  stop.onclick=stopRecording;
  folder.hidden=!window.isSecureContext || !window.showDirectoryPicker;
  el('path').textContent='Browser-Download · bis 128 MiB pro Clip'+
    (!window.isSecureContext?' · Ordnerwahl mit HTTPS':'');
  folder.onclick=async()=>{
    busy=true;
    render();
    try {
      directory=await window.showDirectoryPicker({id:'reolink-video',mode:'readwrite'});
      el('path').textContent=directory.name+'/';
    } catch (e) {
      if (e.name!=='AbortError') info.textContent='Ordnerwahl blockiert. Bisheriges Ziel bleibt aktiv.';
    } finally {busy=false;render();}
  };

  // The Visu owns the source. Never stop, unmute or change its tracks.
  let source=null, selected=null, choices=[], watch, blocked=false;
  const active=t=>t.readyState==='live' && t.enabled && !t.muted;
  function tracks() {
    if (!source) return [];
    const picture=source.getVideoTracks().find(active);
    if (!picture) return [];
    return [picture,...source.getAudioTracks().filter(active).slice(0,1)];
  }
  function status() {
    const available=tracks();
    live=!!available.length && video.readyState>=2 && !video.paused;
    hint.hidden=live;
    if (live) mode='Live · Symcon · '+(available.length>1?'mit Ton':'ohne Tonspur');
    else if (source) hint.textContent='Warte auf das Kamerabild …';
    render();
  }
  function disconnect() {
    live=false;
    selected=source=null;
    video.srcObject=null;
    hint.hidden=false;
    hint.textContent='Kamerastream unterbrochen';
    stopRecording();
  }
  function attach(item) {
    selected=item;
    source=item.stream;
    video.srcObject=source;
    video.play().then(status).catch(()=>{
      if (selected!==item) return;
      disconnect();
      hint.textContent='Stream kann nicht abgespielt werden.';
    });
    status();
  }
  video.onplaying=status;
  function identify(node) {
    if (extension) return false;
    for (let depth=0;node && depth<8;depth++) {
      for (const name of ['data-media-id','data-object-id','data-id','mediaid','objectid','id']) {
        const value=node.getAttribute(name)||'';
        if (value===mediaId || value.endsWith('-'+mediaId) || value.endsWith('_'+mediaId)) return true;
      }
      node=node.parentElement || node.getRootNode().host;
    }
    return false;
  }
  function candidates() {
    const list=[];
    blocked=false;
    function scan(root) {
      for (const node of root.querySelectorAll('*')) {
        if (node.shadowRoot) scan(node.shadowRoot);
        if (extension && node.localName==='iframe' && node.contentDocument) scan(node.contentDocument);
        if (node.localName!=='video' || node===video || !node.isConnected) continue;
        const stream=node.srcObject;
        if (!stream?.getVideoTracks || !stream.getVideoTracks().some(active)) continue;
        if (stream.getTracks().some(t=>t.getSettings?.().deviceId || t.getSettings?.().displaySurface)) continue;
        const match=identify(node);
        if (!match && (!node.getClientRects().length || node.paused)) continue;
        if (!list.some(item=>item.stream===stream)) list.push({node,stream,match});
      }
    }
    let page;
    try {page=extension?document:window.parent.document;}
    catch (error) {
      blocked=error.name==='SecurityError'?'isolated':'failed';
      return list;
    }
    try {scan(page);} catch {blocked='failed';}
    return list;
  }
  function refresh() {
    if (selected && (!selected.node.isConnected || selected.node.srcObject!==source ||
        !source.getVideoTracks().some(t=>t.readyState==='live'))) disconnect();
    if (source) {
      status();
      if (!live && recorder?.state==='recording') stopRecording();
      if (live || busy) return;
    }
    if (busy) return;
    choices=candidates();
    const matches=extension && choices.length===1 ? choices : choices.filter(item=>item.match);
    choose.hidden=matches.length===1 || !choices.length;
    if (matches.length===1 && !source) attach(matches[0]);
    else if (!source) {
      hint.textContent=blocked==='isolated'?'Die Visu isoliert diese Kachel. Kamera öffnen und die Erweiterung „Reolink · Video am Visu-PC“ im Browser anklicken.':
        blocked?'Fehler beim Lesen der Videospuren in der Visu.':
        choices.length?'Stream auswählen und vor Start das Kamerabild prüfen.':
        '„Kamera Stream“ in derselben Visu-Ansicht anzeigen und geöffnet lassen.';
    }
  }
  choose.onclick=()=>{
    if (busy) return;
    choices=candidates();
    if (!choices.length) return refresh();
    const index=(choices.findIndex(item=>item.stream===source)+1)%choices.length;
    attach(choices[index]);
    choose.textContent=choices.length>1?'Stream '+(index+1)+' / '+choices.length+' · Weiter':'Stream auswählen';
  };
  function cleanup() {
    clearInterval(watch);
    disconnect();
    if (lastUrl) URL.revokeObjectURL(lastUrl);
  }
  window.addEventListener('pagehide',cleanup);
  function connect() {
    clearInterval(watch);
    refresh();
    watch=setInterval(refresh,1500);
  }
  window.addEventListener('pageshow',connect);
  function filename() {
    const now=new Date();
    const local=new Date(now.getTime()-now.getTimezoneOffset()*60000);
    return 'Reolink_'+local.toISOString().slice(0,-1).replace('T','_').replace(/[:.]/g,'-')+'.webm';
  }
  start.onclick=async()=>{
    if (start.disabled) return;
    busy=true;
    render();
    let capture, writer, failed=false, pending=Promise.resolve(), bytes=0;
    async function abort() {
      try {await writer?.abort();} catch {}
      info.textContent='Aufnahme nicht gespeichert. Livebild, Zielordner und freien Platz prüfen.';
      capture?.getTracks().forEach(track=>track.stop());
      recorder=null;
      busy=false;
      render();
    }
    try {
      const name=filename();
      const chunks=[];
      if (directory) {
        const file=await directory.getFileHandle(name,{create:true});
        if ((await file.getFile()).size) throw Error('Datei existiert');
        writer=await file.createWritable();
      } else {
        writer={
          write(data){chunks.push(data);},
          close(){
            const url=URL.createObjectURL(new Blob(chunks,{type:'video/webm'}));
            const link=document.createElement('a');
            link.href=url;
            link.download=name;
            link.textContent='Clip herunterladen';
            el('download').replaceChildren(link);
            link.click();
            if (lastUrl) URL.revokeObjectURL(lastUrl);
            lastUrl=url;
          },
          abort(){chunks.length=0;}
        };
      }
      if (!live) throw Error('Kein Bild');
      const available=tracks();
      if (!available.length) throw Error('Kein Stream');
      capture=new MediaStream();
      for (const track of available) capture.addTrack(track.clone());
      capture.getVideoTracks()[0].onended=stopRecording;
      recorder=new MediaRecorder(capture,{mimeType:'video/webm'});
      recorder.ondataavailable=({data})=>{
        if (!data.size) return;
        pending=pending.then(async()=>{
          if (failed) return;
          await writer.write(data);
          bytes+=data.size;
          if (!directory && bytes>=128*1024*1024) stopRecording();
        }).catch(()=>{failed=true;stopRecording();});
      };
      recorder.onerror=()=>{failed=true;stopRecording();};
      recorder.onstop=async()=>{
        render();
        info.textContent='Wird gespeichert …';
        await pending;
        if (failed || !bytes) return abort();
        try {await writer.close();} catch {return abort();}
        capture.getTracks().forEach(track=>track.stop());
        info.textContent=directory?'Gespeichert.': 'Download angefordert. Bei Bedarf den Link verwenden.';
        recorder=null;
        busy=false;
        render();
      };
      recorder.start(1000);
      el('path').textContent=(directory?directory.name:'Download')+'/'+name;
      info.textContent='Zum Speichern Stopp drücken und diese Seite geöffnet lassen.';
      badge.className='recording';
      const since=Date.now();
      function tick() {
        const seconds=Math.floor((Date.now()-since)/1000);
        badge.textContent='● Aufnahme '+(capture.getAudioTracks().length?'mit Ton ':'ohne Ton ')+Math.floor(seconds/60)+':'+String(seconds%60).padStart(2,'0');
      }
      tick();
      timer=setInterval(tick,500);
      render();
    } catch {await abort();}
  };
  function warn(e) {
    if (recorder) {e.preventDefault();e.returnValue=true;}
  }
  window.addEventListener('beforeunload',warn);
  el('close').hidden=!extension;
  el('close').onclick=()=>{
    if (busy) return;
    cleanup();
    window.removeEventListener('beforeunload',warn);
    window.removeEventListener('pagehide',cleanup);
    window.removeEventListener('pageshow',connect);
    host.remove();
  };
  if (!supported) info.textContent='Dieser Browser unterstützt keine WebM-Aufnahme.';
  render();
  connect();
})();
