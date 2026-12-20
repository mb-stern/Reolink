// No webcam, files or network are used by the simulated recorder.
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const source = fs.readFileSync(__dirname+'/../Reolink/LocalVideo.html','utf8').split('<script>')[1].split('</script>')[0];
const ui = {}, track = {stop(){this.stopped=true;}};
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
    static isTypeSupported(mime){return mime==='video/webm';}
    start(ms){assert.equal(ms,1000); this.state='recording'; this.ondataavailable({data:{size:12}});}
    stop(){this.state='inactive';this.ondataavailable({data:{size:4}});this.onstop();}
}
let clicked=0, frames=0;
ui.preview={getContext:()=>({drawImage(){frames++;}}),captureStream:()=>({getTracks:()=>[track]})};
ui.source={videoWidth:640,videoHeight:480,requestVideoFrameCallback(fn){this.paint=fn;},
    async play(){},removeAttribute(){},load(){}};
ui.download={replaceChildren(link){this.link=link;}};
const context={
    document:{getElementById:id=>ui[id]??={},addEventListener(){},
        createElement:()=>({click(){clicked++;}})},
    location:{hash:'#/12328/36628',pathname:'/'},
    isSecureContext:true,AbortController,Blob,
    URL:{createObjectURL:()=> 'blob:clip',revokeObjectURL(){}},
    async fetch(url,options){
        assert.equal(url,'/hook/reolink_11111?video=1');
        assert.equal(options.redirect,'error');
        assert.equal(options.body,'key');
        assert.equal(options.credentials,context.origin==='null'?'omit':'same-origin');
        return {status:context.status||200,blob:async()=>({size:15})};
    },
    async createImageBitmap(){return {width:640,height:480,close(){}};},
    MediaRecorder:Recorder,addEventListener(){},setInterval,clearInterval,setTimeout(){},clearTimeout(){},
    async showDirectoryPicker(opts){assert.equal(opts.mode,'readwrite');return directory;}
};
context.parent=context.window=context;
function open(){
    vm.runInNewContext(source.replace('__INSTANCE_ID__','11111').replace('__MEDIA_ID__','45678')
        .replace('__VIDEO_KEY__','key'),context);
}
(async()=>{
    const flush=()=>new Promise(resolve=>setImmediate(resolve));
    open();
    assert.equal(ui.source.src,'/wfc/12328/proxy/45678');
    assert(ui.start.disabled);
    ui.source.paint();
    assert(!ui.start.disabled && !ui.folder.hidden && frames===1);
    await ui.folder.onclick();
    await ui.start.onclick();
    assert(!ui.stop.disabled && ui.start.disabled);
    assert.match(ui.path.textContent,/^Clips\/Reolink_.*\.webm$/);
    ui.stop.onclick();
    await flush();
    assert.deepEqual(chunks,[12,4]);
    assert.equal(closed,1);
    assert(track.stopped && !ui.start.disabled);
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
    open();
    ui.source.onerror();
    await flush();
    assert(ui.folder.hidden && !ui.start.disabled && frames===2);
    await ui.start.onclick();
    ui.stop.onclick();
    await flush();
    assert.equal(clicked,1);
    assert.match(ui.download.link.download,/\.webm$/);
    context.origin='null';
    for (const status of [204,403,404,429,502]) {
        context.status=status;
        open();
        await flush();
        assert(ui.start.disabled && !ui.hint.hidden && !ui.badge.textContent.includes('Live'));
        assert(ui.hint.textContent.includes('HTTP '+status));
    }
    context.status=200;
    open();
    await flush();
    assert(!ui.start.disabled && ui.hint.hidden && frames===3);
    console.log('Symcon stream, local clips and HTTP fallback passed');
})().catch(e=>{console.error(e);process.exitCode=1;});
