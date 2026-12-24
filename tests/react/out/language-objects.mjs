import * as React from "react";
// tests/react/language/objects.mjs
const log = (...values) => console.log(...values.map((value) => typeof value === "object" && value !== null ? JSON.stringify(value) : String(value)));
const attempt = (callback) => {
	try {
		return callback();
	} catch (error) {
		return `${error.name}: ${error instanceof Error}`;
	}
};
log(hoisted());
const later = "later";
function hoisted() {
	return typeof read;
	function read() {
		return later;
	}
}
const readLater = () => value;
let value = 1;
value++;
log(readLater());
let count = 0;
const next = () => ++count;
log(((...all) => all)(next(), ...[next(), next()], next(), ...[], count), Math.max(...[1, 5], 3));
const copy = { ...React };
log(typeof copy.useState, copy.createElement === React.createElement, "useId" in React, Object.keys(copy).includes("memo"));
const object = Object.create({ inherited: 1 }, {
	hidden: { value: 2 },
	shown: {
		value: 3,
		enumerable: true,
		writable: true
	}
});
Object.defineProperty(object, "computed", {
	get: () => 4,
	enumerable: true,
	configurable: true
});
log(object, Object.getOwnPropertyNames(object), Object.getOwnPropertyDescriptor(object, "hidden"), "inherited" in object, Object.hasOwn(object, "inherited"));
log(attempt(() => object.hidden = 5), attempt(() => object.computed = 5), attempt(() => delete object.hidden), Reflect.set(object, "hidden", 5), Reflect.deleteProperty(object, "computed"));
const frozen = Object.freeze({ list: [1] });
frozen.list.push(2);
log(frozen, attempt(() => frozen.other = 1), Object.isFrozen(frozen), Reflect.ownKeys({
	b: 1,
	2: 1,
	a: 1,
	1: 1,
	[Symbol.iterator]: 1
}).map(String));
const holes = [
	1,
	,
	3
];
holes.length = 5;
log(holes.length, 1 in holes, holes.map((x) => x * 2).length, holes.flat(), Object.keys(holes), [...holes].map(String));
log(Array.prototype.map.call("abc", (x) => x + x), Array.from({
	length: 3,
	1: "b"
}).map(String), Array.prototype.push.call({ length: 1 }, "x"));
var List = class extends Array {
	last() {
		return this.at(-1);
	}
};
log(List.from([
	1,
	2,
	3
]).filter((x) => x > 1) instanceof List, new List(1, 2, 3).map((x) => x * 2).last(), Array.isArray(new List()));
const closing = (name) => ({ [Symbol.iterator]: () => ({
	next: () => ({
		value: name,
		done: false
	}),
	return() {
		log("closed", name);
		return {};
	}
}) });
for (const item of closing("break")) {
	log(item);
	break;
}
const [first, second] = closing("pattern");
log(first, second);
function* numbers() {
	try {
		const received = yield 1;
		log("received", received);
		yield* [2, 3];
		return 4;
	} finally {
		log("finally");
	}
}
const generator = numbers();
log(generator.next(), generator.next("a"), generator.return("b"), generator.next(), [...numbers()]);
log(numbers().map((x) => x * 2).filter((x) => x > 2).take(1).toArray(), Iterator.from([1, 2]).some((x) => x === 2));
const amount = { [Symbol.toPrimitive]: (hint) => hint === "number" ? 42 : hint };
var Even = class {
	static [Symbol.hasInstance](x) {
		return x % 2 === 0;
	}
	get [Symbol.toStringTag]() {
		return "Even";
	}
};
log(+amount, `${amount}`, amount + "", 2 instanceof Even, 3 instanceof Even, Object.prototype.toString.call(new Even()), Object.prototype.toString.call(null));
log("2026-12-24".replace(/(?<year>\d+)-(?<month>\d+)-(?<day>\d+)/, "$<day>.$<month>.$<year> $& $1"), "a1b22".replace(/\d+/g, (match, index) => `[${match}@${index}]`));
log([..."x1y2".matchAll(/([a-z])(\d)/g)].map((match) => [match.index, ...match]), "$10 €20".match(/(?<=€)\d+/)[0], "a, b,c".split(/\s*,\s*/), "aBc".split(/(b)/i));
const sticky = /a/y;
log(sticky.test("aab"), sticky.lastIndex, sticky.test("aab"), sticky.test("aab"), sticky.lastIndex, /\p{Lu}\p{Pd}/u.test("Ä–"), /[^\w-]/.source, String(/a\/b/gi));
log(3, [..."😀a"].length, "😀a".charCodeAt(1), "😀a".replace(/./gu, "-"), "ẞ".toLowerCase(), "İ".toLowerCase().length);
log(1.005.toFixed(2), 2.5.toFixed(0), 1.45.toFixed(1), .1.toFixed(20), 255 .toString(16), .5.toString(2), 1234.5678.toExponential(2), 123e-6.toPrecision(2), 31, parseInt("12px"), 0, 1e3, 5e-324);
function Old(name) {
	this.name = name;
}
Old.prototype.greet = function() {
	return `Hi ${this.name}`;
};
const bound = Old.prototype.greet.bind({ name: "bound" });
log(new Old("a").greet(), bound(), bound.name, bound.length, attempt(() => new (() => 1)()), Reflect.construct(Old, ["b"]).greet(), Old.length);
const proxy = new Proxy({}, {
	get: (target, key) => key in target ? target[key] : `no ${String(key)}`,
	has: () => true
});
proxy.a = 1;
log(proxy.a, proxy.b, "c" in proxy);
const map = /* @__PURE__ */ new Map([[NaN, "nan"], [0, "zero"]]);
for (const [key] of map) {
	if (key === 0) map.set("added", 1);
	log(String(key), map.get(NaN), map.has(-0));
}
log([...(/* @__PURE__ */ new Set([
	1,
	2,
	3
])).intersection(/* @__PURE__ */ new Set([
	2,
	3,
	4
]))], Object.groupBy([
	1,
	2,
	3
], (x) => x % 2 ? "odd" : "even"), [...Map.groupBy([1, 2], (x) => x % 2).keys()]);
var Later = class extends Promise {};
Promise.all([
	1,
	Promise.resolve(2),
	{ then: (resolve) => resolve("thenable") }
]).then((all) => log(all));
Promise.allSettled([Promise.reject(/* @__PURE__ */ new Error("no")), 1]).then((all) => log(all.map((x) => x.status)));
Promise.any([Promise.reject(1)]).catch((error) => log(error.name, error.errors));
log(Later.resolve(1).then(() => {}) instanceof Later);
const { promise, resolve } = Promise.withResolvers();
promise.finally(() => log("settled")).then(log);
resolve("done");
