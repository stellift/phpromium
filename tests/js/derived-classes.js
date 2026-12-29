const printed=[];const print=v=>printed.push(String(v));
const out=[];const log=v=>out.push(JSON.stringify(v));
class A{constructor(x){this.x=x;this.nt=new.target.name}who(){return 'A'+this.x}}
class B extends A{constructor(x,y){super(x*2);this.y=y}who(){return 'B'+super.who()+this.y}}
class C extends B{f=this.x+1;#p=3;constructor(x){super(x,x+1);this.z=this.f+this.#p}}
class D extends B{}
class E extends D{g='g';constructor(...a){super(...a);this.n=a.length}}
class F extends A{constructor(r){super(1);if(r===1)return {r};if(r===2)return;if(r===3)return 5}}
class G extends A{constructor(r){if(r)super(r)}}
class H extends A{constructor(r){try{super(r);if(r===3)throw new Error('h')}catch(e){this.caught=e.message}}}
class I extends A{constructor(r){const s=()=>super(r);s();this.i=new.target===I}}
class J extends Array{constructor(n){super();this.push(n,n+1)}}
class K extends Error{constructor(m){super(m);this.name='K'}}
class L extends A{bad=(()=>{if(L.fail)throw new Error('field');return 1})();constructor(x){let c='';try{super(x)}catch(e){c=e.message}if(c)return{c};}}
function Old(v){this.v=v;if(v===7)return{seven:7}}Old.prototype.m=function(){return this.v};
class M extends Old{constructor(v){super(v);this.k=1}}
class O extends null{constructor(){super()}}
class P extends B{constructor(x){super(x,1);const o={};for(let i=0;i<3;i++)o[i]=x+i;this.o=o}}
const T=(f)=>{try{return f()}catch(e){return e.constructor.name}};
function run(i,v){log([new A(v),new B(v,2),new B(v,2).who(),new C(v),new D(v,1),new E(v,1,2),T(()=>new F(i%4)),T(()=>new G(i%2)),T(()=>new G(0)),new H(i%5),new I(v),[...new J(v)],new J(1)instanceof J,new K('m').name,new K('q').message,new L(v),new M(v),new M(7),new M(v).m&&new M(v).m(),T(()=>new O()),new P(v),T(()=>B(1)),Object.getPrototypeOf(new C(1))===C.prototype,Reflect.construct(B,[1,2],C)instanceof C,Reflect.construct(B,[1,2],C).nt])}
for(let i=0;i<1300;i++){out.length=0;run(i,i<1290?i%6:'s')}print(out.join());L.fail=true;for(let i=0;i<20;i++){out.length=0;run(i,i<9?0.5:2**31)}print(out.join('\n'));
let c=0;class Q extends A{constructor(i){super(i);if(i===1299)c.x.y.z;c++}}for(let i=0;i<1400;i++)T(()=>new Q(i));print(c);
class Deep extends A{constructor(n){super(n);this.next=n>0?new Deep(n-1):null}}let d=new Deep(50),k=0;while(d){k++;d=d.next}print(k);
const expected=["[{\"x\":\"s\",\"nt\":\"A\"},{\"x\":null,\"nt\":\"B\",\"y\":2},\"BANaN2\",{\"x\":null,\"nt\":\"C\",\"y\":\"s1\",\"f\":null,\"z\":null},{\"x\":null,\"nt\":\"D\",\"y\":1},{\"x\":null,\"nt\":\"E\",\"y\":1,\"g\":\"g\",\"n\":3},\"TypeError\",{\"x\":1,\"nt\":\"G\"},\"ReferenceError\",{\"x\":4,\"nt\":\"H\"},{\"x\":\"s\",\"nt\":\"I\",\"i\":true},[\"s\",\"s1\"],true,\"K\",\"q\",{\"x\":\"s\",\"nt\":\"L\",\"bad\":1},{\"v\":\"s\",\"k\":1},{\"seven\":7,\"k\":1},\"s\",\"TypeError\",{\"x\":null,\"nt\":\"P\",\"y\":1,\"o\":{\"0\":\"s0\",\"1\":\"s1\",\"2\":\"s2\"}},\"TypeError\",true,true,\"C\"]","[{\"x\":2147483648,\"nt\":\"A\"},{\"x\":4294967296,\"nt\":\"B\",\"y\":2},\"BA42949672962\",{\"x\":4294967296,\"nt\":\"C\",\"y\":2147483649,\"f\":4294967297,\"z\":4294967300},{\"x\":4294967296,\"nt\":\"D\",\"y\":1},{\"x\":4294967296,\"nt\":\"E\",\"y\":1,\"g\":\"g\",\"n\":3},\"TypeError\",{\"x\":1,\"nt\":\"G\"},\"ReferenceError\",{\"x\":4,\"nt\":\"H\"},{\"x\":2147483648,\"nt\":\"I\",\"i\":true},[2147483648,2147483649],true,\"K\",\"q\",{\"c\":\"field\"},{\"v\":2147483648,\"k\":1},{\"seven\":7,\"k\":1},2147483648,\"TypeError\",{\"x\":4294967296,\"nt\":\"P\",\"y\":1,\"o\":{\"0\":2147483648,\"1\":2147483649,\"2\":2147483650}},\"TypeError\",true,true,\"C\"]","1399","51"];
const failures=expected.filter((text,index)=>{if(printed[index]===text)return false;console.log("FAIL "+index+": "+printed[index]+" != "+text);return true}).length;
console.log(failures===0?"derived-classes: ok":failures+" failures");
if(failures>0)throw new Error("derived-classes failed");
