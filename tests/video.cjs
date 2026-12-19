// No webcam, files or network are used by the simulated recorder.
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const source = fs.readFileSync(__dirname+'/../REOCAM/VisuRecorder/recorder.js','utf8');
const ui = {};
let recorded, refresh;
class Track {
    constructor(kind){Object.assign(this,{kind,readyState:'live',enabled:true,muted:false});}
    clone(){return new Track(this.kind);}
    stop(){this.readyState='ended';}
}
class Stream {
    constructor(...tracks){this.tracks=tracks;}
    getTracks(){return this.tracks;}
    getAudioTracks(){return this.tracks.filter(t=>t.kind==='audio');}
    getVideoTracks(){return this.tracks.filter(t=>t.kind==='video');}
    addTrack(t){this.tracks.push(t);}
}
const picture=new Track('video'), sound=new Track('audio');
const camera=new Stream(picture,sound);
const tile={srcObject:camera,localName:'video',isConnected:true,getAttribute:k=>k==='data-object-id'?'45678':'',
    getRootNode:()=>({}),getClientRects:()=>[{}]};
let tiles=[tile];
const chunks = [], names=[];
let closed=0, aborted=0, fail=false, size=0;
const directory={
    name:'Clips',
    async getFileHandle(name,options){
        assert(options.create);
        names.push(name);
        return {
            async getFile(){return {name,size};},
            async createWritable(){return {
                async write(data){
                    if (fail) throw Error('disk full');
                    await Promise.resolve();
                    chunks.push(data.size);
                },
                async close(){closed++;}, async abort(){aborted++;}
            };}
        };
    }
};
class Recorder {
    constructor(stream){recorded=stream;}
    static isTypeSupported(mime){return mime==='video/webm';}
    start(ms){assert.equal(ms,1000); this.state='recording'; this.ondataavailable({data:{size:12}});}
    stop(){this.state='inactive';this.ondataavailable({data:{size:4}});this.onstop();}
}
let clicked=0;
ui.preview={readyState:3,paused:false,async play(){}};
ui.download={replaceChildren(link){this.link=link;}};
const context={
    document:{getElementById:()=>null,querySelectorAll:()=>tiles,body:{append(){}},
        createElement:()=>({style:{},remove(){},attachShadow:()=>({getElementById:id=>ui[id]??={}}),click(){clicked++;}})},
    removeEventListener(){},
    isSecureContext:true,Blob,MediaStream:Stream,
    URL:{createObjectURL:()=> 'blob:clip',revokeObjectURL(){}},
    MediaRecorder:Recorder,addEventListener(){},
    setInterval(fn,ms){if(ms===1500) refresh=fn;},clearInterval(){},
    async showDirectoryPicker(opts){assert.equal(opts.mode,'readwrite');return directory;}
};
context.parent=context.window=context;
function open(){
    vm.runInNewContext(source.replace('__MEDIA_ID__','45678'),context);
}
(async()=>{
    const flush=()=>new Promise(resolve=>setImmediate(resolve));
    open();
    await flush();
    assert.equal(ui.preview.srcObject,camera);
    assert(!ui.start.disabled && !ui.folder.hidden && ui.choose.hidden);
    assert.match(ui.badge.textContent,/mit Ton/);
    await ui.folder.onclick();
    await ui.start.onclick();
    assert(!ui.stop.disabled && ui.start.disabled);
    assert.match(ui.path.textContent,/^Clips\/Reolink_.*\.webm$/);
    ui.stop.onclick();
    await flush();
    assert.deepEqual(chunks,[12,4]);
    assert.equal(closed,1);
    assert(!ui.start.disabled && recorded.getTracks().length===2);
    assert(recorded.getTracks().every(t=>t.readyState==='ended'));
    assert(camera.getTracks().every(t=>t.readyState==='live'));
    size=42;
    await ui.start.onclick();
    assert.equal(closed,1);
    assert(!ui.start.disabled);
    size=0;
    fail=true;
    await ui.start.onclick();
    await flush();
    assert.equal(aborted,1);
    assert.match(ui.info.textContent,/nicht gespeichert/);
    fail=false;
    await ui.start.onclick();
    ui.stop.onclick();
    await flush();
    assert.equal(closed,2);
    context.isSecureContext=false;
    tile.srcObject=new Stream(picture);
    tile.getAttribute=()=>'';
    ui.preview.srcObject=null;
    open();
    assert(ui.start.disabled && !ui.choose.hidden);
    ui.choose.onclick();
    await flush();
    assert(ui.folder.hidden && !ui.start.disabled);
    assert.match(ui.badge.textContent,/ohne Tonspur/);
    await ui.start.onclick();
    assert.equal(recorded.getAudioTracks().length,0);
    tile.isConnected=false;
    refresh();
    await flush();
    assert.equal(clicked,1);
    assert(ui.start.disabled && picture.readyState==='live');
    assert.match(ui.download.link.download,/\.webm$/);
    tiles=[];
    open();
    assert(ui.start.disabled && !ui.hint.hidden);
    context.parent={get document(){throw Error('blocked');}};
    open();
    assert.match(ui.hint.textContent,/Fehler/);
    context.parent={get document(){throw Object.assign(Error(),{name:'SecurityError'});}};
    open();
    assert.match(ui.hint.textContent,/isoliert/);
    context.chrome={runtime:{id:'extension'}};
    tile.isConnected=true;
    tile.srcObject=camera;
    tiles=[tile];
    open();
    await flush();
    assert(!ui.close.hidden && !ui.start.disabled && ui.preview.srcObject===camera);
    await ui.start.onclick();
    assert.equal(recorded.getAudioTracks().length,1);
    ui.stop.onclick();
    await flush();
    ui.close.onclick();
    assert.equal(clicked,2);
    assert.equal(picture.readyState,'live');
    console.log('Live stream, audio, camera selection, disconnect and local recording passed');
})().catch(e=>{console.error(e);process.exitCode=1;});
