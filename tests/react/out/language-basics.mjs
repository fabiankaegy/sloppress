// tests/react/language/basics.mjs
const log = (...v) => console.log(...v.map((x) => typeof x === "object" && x !== null && !(x instanceof Error) ? JSON.stringify(x) : String(x)));
log("12", 12, 1 / 0, -1 / 0, NaN, 1, -1, 1024, 1 / 3, 1e21, 2.5, .1 + .2, true, Object.is(-0, 0));
log("a", "b", 0, "d", "", "truthy", 1, 2, false, false);
log(true, false, true, false, [1] == 1, false, true, true);
log("object", "undefined", "number", "string", "function", "object", typeof Symbol(), "bigint", typeof notDefined);
let { a, b: { c = 5, ...rest }, ...others } = {
	a: 1,
	b: {
		d: 2,
		e: 3
	},
	f: 4,
	g: null
};
log(a, c, rest, others);
let [x, , y = 9, ...zs] = [
	1,
	2,
	void 0,
	4,
	5
];
log(x, y, zs);
[x, y] = [y, x];
log(x, y);
function defaults(p = 1, { q = p + 1, r } = {}, ...more) {
	return [
		p,
		q,
		r,
		more,
		arguments.length
	];
}
log(defaults(), defaults(5, { r: null }, 1, 2), defaults.length, defaults.name);
const fns = [];
for (let i = 0; i < 3; i++) fns.push(() => i);
log(fns.map((f) => f()));
var vs = [];
for (var j = 0; j < 3; j++) vs.push(() => j);
log(vs.map((f) => f()));
const fo = [];
for (const k of ["a", "b"]) {
	let n = k;
	n += "!";
	fo.push(() => n + k);
}
log(fo.map((f) => f()));
let counter = 0;
const inc = () => ++counter;
inc();
inc();
log(counter, counter++, counter--, --counter, 5, -"5", -6, !0);
log(hoisted());
function hoisted() {
	return later();
	function later() {
		return "hoisted";
	}
}
var A = class A {
	#p = 1;
	static count = 0;
	static #s = 7;
	y = this.#p + 1;
	constructor(v) {
		this.v = v;
		A.count++;
	}
	get p() {
		return this.#p;
	}
	set p(v) {
		this.#p = v * 2;
	}
	#m() {
		return "private" + this.#p;
	}
	m() {
		return this.#m();
	}
	static s() {
		return A.#s;
	}
	toString() {
		return `A(${this.v})`;
	}
	static isA(o) {
		return #p in o;
	}
};
var B = class extends A {
	z = 3;
	constructor() {
		super("b");
		this.w = 1;
	}
	m() {
		return "B" + super.m();
	}
	get p() {
		return super.p + 100;
	}
	static s() {
		return super.s() + 1;
	}
};
const o = new A(1);
o.p = 5;
const bb = new B();
log(o, o.p, o.m(), `${o}`, A.count, A.s(), bb, bb.m(), bb.p, B.s(), bb instanceof A, o instanceof B, A.isA(bb), A.isA({}), B.name, Object.keys(bb));
var E2 = class extends Error {
	constructor(m) {
		super(m);
		this.name = "E2";
	}
};
try {
	throw new E2("boom");
} catch (e) {
	log(e instanceof E2, e instanceof Error, e.message, String(e));
} finally {
	log("finally");
}
try {
	null.x;
} catch (e) {
	log(e.name, e.message);
}
try {
	undefinedFn();
} catch ({ name, message }) {
	log(name, message);
}
try {
	({}).foo();
} catch (e) {
	log(e.name);
}
function* gen(n) {
	let r = 0;
	try {
		while (r < n) {
			const got = yield r++;
			if (got) r = got;
		}
		return "done";
	} finally {
		log("cleanup");
	}
}
log([...gen(3)]);
const g = gen(10);
log(g.next(), g.next(5), g.return("early"), g.next());
for (const v of gen(5)) if (v === 1) break;
function* outer() {
	yield yield* gen(2);
	yield* [7, 8];
}
log([...outer()]);
log(((a, b) => a + b)(...[1, 2]), Math.max(...[
	1,
	5,
	3
]), [..."héllo😀"].length, 7, "😀".charCodeAt(1), "😀".slice(0, 1) === "\ud83d", "abc".at(-1));
switch (3) {
	case 3:
		log("three");
		log("four");
}
switch ("z") {
	default:
		log("default");
		log("fall");
}
outer2: for (let i = 0; i < 3; i++) for (let k = 0; k < 3; k++) {
	if (k === 1) continue outer2;
	if (i === 2) break outer2;
	log(i, k);
}
for (let i = 0; i < 4; i++) switch (i) {
	case 1: continue;
	case 2: break;
	default: log("sw", i);
}
const obj = {
	get full() {
		return this.first + 1;
	},
	first: 1,
	["comp"]: 2,
	m() {
		return this.first;
	},
	2: "two",
	1: "one"
};
log(obj, obj.full, Object.entries(obj).length, "first" in obj, delete obj.first, obj.first);
log(obj?.nope?.deep.er, obj.nope?.(), obj?.["m"] !== void 0, obj.m?.());
let u;
u ??= 4;
u ||= 5;
u &&= 6;
log(u);
obj.cnt ??= 1;
obj.cnt += 2;
obj.cnt++;
log(obj.cnt);
const tag = (s, ...v) => s.raw.join("|") + v.join(",");
log(tag`a${1}\n${2}c`, `x1,2y[object Object]`);
log([
	3,
	1,
	2
].sort(), [
	10,
	9,
	1
].sort(), [
	10,
	9,
	1
].sort((a, b) => a - b), [
	1,
	2,
	3
].reduce((a, b) => a + b), [[1, [2]], 3].flat(1e400), [
	1,
	2,
	3,
	4
].splice(1, 2), [
	1,
	2,
	3
].includes(2), Array.from({ length: 3 }, (_, i) => i * 2));
log("a-b-c".split("-"), "aXbX".replace(/x/gi, (m) => m + "!"), "John Smith".replace(/(\w+)\s(\w+)/, "$2, $1"), "x".padStart(3, "ab"), /(?<y>\d{4})-(?<m>\d\d)/.exec("on 2024-05")?.groups.y, "a1b2".match(/\d/g), "test".search(/s/));
const m = /* @__PURE__ */ new Map([["a", 1], [NaN, 2]]);
m.set("b", { x: 1 });
log(m.get(NaN), m.size, [...m.keys()].length, [.../* @__PURE__ */ new Set([
	1,
	1,
	2,
	"1"
])]);
m.forEach((v, k) => log(k));
const ws = /* @__PURE__ */ new WeakMap();
ws.set(m, 1);
log(ws.get(m), ws.has({}));
log(JSON.stringify({
	a: [1, {
		b: void 0,
		c: null,
		d: () => 1,
		e: NaN,
		f: /* @__PURE__ */ new Date(0)
	}],
	"k\"": "v\n<\/script>"
}), JSON.stringify([1, { a: 2 }], null, 2), JSON.parse("{\"a\":[1,2,{\"b\":null}],\"1\":1.0}"));
const sleep = (ms, v) => new Promise((r) => setTimeout(() => r(v), ms));
(async () => {
	log("start");
	const r = await Promise.all([
		sleep(20, "slow"),
		sleep(5, "fast"),
		3
	]);
	log(r);
	try {
		await Promise.reject(/* @__PURE__ */ new TypeError("no"));
	} catch (e) {
		log(e.name);
	}
	for await (const v of (async function* () {
		yield 1;
		await sleep(1);
		yield 2;
	})()) log("av", v);
	return "end";
})().then(log).finally(() => log("fin"));
Promise.resolve().then(() => log("micro"));
setTimeout(() => log("macro"), 0);
log("sync");
const p = new Proxy({}, {
	get: (t, k) => `prop:${String(k)}`,
	has: () => true
});
log(p.foo, "x" in p);
log(1234.5678.toFixed(2), 255 .toString(2), 1234e-9.toString(), parseInt("12px"), parseFloat("1.5e3x"), 0, 31, 25 .toString(36), 1e-7.toFixed(10));
log(new Date(Date.UTC(2024, 0, 31)).toISOString(), (/* @__PURE__ */ new Date("2024-02-30T00:00:00Z")).getTime() || "x", new Date(2024, 0, 31).getMonth(), (/* @__PURE__ */ new Date("2024-03-05")).getUTCDate());
log([
	1,
	2,
	3
].toString(), String([1, [2, 3]]), String({}), String(null), [
	void 0,
	null,
	1
].join(), ``, "", "[object Object]", 1, NaN, 2);
label: {
	log("in");
	if (a) break label;
	log("never");
}
do
	a++;
while (a < 5);
log(a, void 0, 3);
var hoistedVar;
log(hoistedVar);
function Foo() {
	return a;
}
const bar = () => Foo();
log(Foo(), bar(), Foo.name, bar.name);
export { bar, Foo as default, a as renamed };
