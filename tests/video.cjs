// No webcam, files or network are used by the simulated recorder.
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const source = fs.readFileSync(__dirname+'/../REOCAM/LocalVideo.html','utf8').split('<script>')[1].split('</script>')[0];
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
const context = {
    document:{getElementById:id=>ui[id]??={async play(){this.playing=true;}}},
    navigator:{mediaDevices:{async getDisplayMedia(options){
        assert.equal(options.audio,false);
        return {getTracks:()=>[track],getVideoTracks:()=>[track]};
    }}},
    URL:{createObjectURL:file=>'blob:'+file.name,revokeObjectURL(){}},
    MediaRecorder:Recorder, addEventListener(){}, setInterval,clearInterval,async showDirectoryPicker(opts){assert.equal(opts.mode,"readwrite");return directory;}
};
context.window=context;
vm.runInNewContext(source,context);
(async()=>{
    ui.file.onchange({target:{files:[{name:'local.mp4'}]}});
    assert.equal(ui.player.src,'blob:local.mp4');
    const flush=()=>new Promise(resolve=>setImmediate(resolve));
    await ui.source.onclick();
    assert(ui.preview.playing && ui.start.disabled);
    await ui.folder.onclick();
    assert(!ui.start.disabled && !names.length);
    await ui.start.onclick();
    assert(!ui.stop.disabled && ui.start.disabled);
    assert.match(ui.path.textContent,/^Clips\/Reolink_.*\.webm$/);
    ui.stop.onclick();
    await flush();
    assert.deepEqual(chunks,[12,4]);
    assert.equal(closed,1);
    assert(!track.stopped && ui.player.src==='blob:'+names[0]);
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
    track.onended();
    await flush();
    assert.deepEqual(chunks,[12,4,12,4]);
    assert.equal(closed,2);
    assert(track.stopped && ui.start.disabled && ui.preview.srcObject===null);
    console.log('Local video simulation passed');
})().catch(e=>{console.error(e);process.exitCode=1;});
