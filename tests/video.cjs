// No webcam, files or network are used by the simulated recorder.
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const source = fs.readFileSync(__dirname+'/../REOCAM/LocalVideo.html','utf8').split('<script>')[1].split('</script>')[0];
const ui = {}, track = {stop(){this.stopped=true;}};
const chunks = [];
let closed = false, size = 10;
const handle = {
    name:'test.webm', async getFile(){return {name:this.name,size};},
    async createWritable(){return {
        async write(data){chunks.push(data);},
        async close(){closed=true;}, async abort(){throw Error('unexpected abort');}
    };}
};
class Recorder {
    static isTypeSupported(mime){return mime==='video/webm';}
    start(ms){assert.equal(ms,1000); this.state='recording'; this.ondataavailable({data:{size:12}});}
    stop(){this.state='inactive';this.ondataavailable({data:{size:4}});this.onstop();}
}
const context = {
    document:{getElementById:id=>ui[id]??={}},
    navigator:{mediaDevices:{async getDisplayMedia(options){
        assert.equal(options.audio,false);
        return {getTracks:()=>[track],getVideoTracks:()=>[track]};
    }}},
    URL:{createObjectURL:file=>'blob:'+file.name,revokeObjectURL(){}},
    MediaRecorder:Recorder, addEventListener(){}, async showSaveFilePicker(){return handle;}
};
context.window=context;
vm.runInNewContext(source,context);
(async()=>{
    ui.file.onchange({target:{files:[{name:'local.mp4'}]}});
    assert.equal(ui.player.src,'blob:local.mp4');
    await ui.prepare.onclick();
    assert.match(ui.info.textContent,/leere Datei/);
    size=0;
    await ui.prepare.onclick();
    await ui.start.onclick();
    assert.equal(ui.stop.hidden,false);
    ui.stop.onclick();
    await new Promise(resolve=>setImmediate(resolve));
    assert.deepEqual(chunks.map(x=>x.size),[12,4]);
    assert(closed && track.stopped && ui.player.src==='blob:test.webm');
    console.log('Local video simulation passed');
})().catch(e=>{console.error(e);process.exitCode=1;});
