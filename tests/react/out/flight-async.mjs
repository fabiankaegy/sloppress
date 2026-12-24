import { Suspense, cache, lazy, use } from "react";
import { client, server } from "../hosts/react-server.mjs";
import { preconnect, prefetchDNS, preinit, preinitModule, preload, preloadModule } from "react-dom";
import { jsx, jsxs } from "react/jsx-runtime";
// tests/react/flight/async.jsx
const c = (name) => client("/clients.js", name);
const Await = c("Await");
const Show = c("Show");
c("Same");
const Box = c("Box");
const Form = c("Form");
const wait = (ms, v) => new Promise((r) => setTimeout(() => r(v), 5 * ms));
async function Slow({ ms = 5, children, v = "slow" }) {
	await wait(ms);
	return /* @__PURE__ */ jsxs("b", { children: [v, children] });
}
async function Now({ v }) {
	return /* @__PURE__ */ jsx("u", { children: v });
}
const asyncNow = () => /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx(Now, { v: "a" }), /* @__PURE__ */ jsx(Now, { v: "b" }, "k")] });
const asyncSlow = () => /* @__PURE__ */ jsxs("div", { children: ["x", /* @__PURE__ */ jsx(Slow, { children: "y" })] });
const asyncRoot = () => /* @__PURE__ */ jsx(Slow, { children: /* @__PURE__ */ jsx(Slow, {
	ms: 2,
	children: "inner"
}) });
const suspense = () => /* @__PURE__ */ jsx(Suspense, {
	fallback: "wait",
	children: /* @__PURE__ */ jsx(Slow, {})
});
const order = () => /* @__PURE__ */ jsx("div", { children: [
	9,
	3,
	6
].map((ms) => /* @__PURE__ */ jsx(Suspense, {
	fallback: "…",
	children: /* @__PURE__ */ jsx(Slow, {
		ms,
		v: ms
	})
}, ms)) });
const promiseProp = () => /* @__PURE__ */ jsx(Suspense, {
	fallback: "w",
	children: /* @__PURE__ */ jsx(Await, { promise: wait(4, { a: [1, /* @__PURE__ */ new Date(5)] }) })
});
const promiseShared = () => {
	const p = wait(3, { x: 1 });
	return /* @__PURE__ */ jsxs(Suspense, { children: [/* @__PURE__ */ jsx(Await, { promise: p }), /* @__PURE__ */ jsx(Await, { promise: p })] });
};
const promiseReject = () => /* @__PURE__ */ jsx(Suspense, {
	fallback: "w",
	children: /* @__PURE__ */ jsx(Await, { promise: wait(1).then(() => {
		throw new Error("no");
	}) })
});
const promiseText = () => /* @__PURE__ */ jsx(Suspense, { children: /* @__PURE__ */ jsx(Await, { promise: wait(1, "z".repeat(1200)) }) });
function Uses({ p }) {
	const a = use(p), b = use(wait(1, "two"));
	return /* @__PURE__ */ jsxs("i", { children: [a, b] });
}
const useHook = () => /* @__PURE__ */ jsx(Suspense, {
	fallback: "u",
	children: /* @__PURE__ */ jsx(Uses, { p: wait(2, "one") })
});
let calls = 0;
const get = cache((k) => {
	calls++;
	return k + calls;
});
const obj = {};
const getObj = cache((o, k) => ({ k }));
async function Cached({ k }) {
	const a = get(k);
	await wait(1);
	const b = get(k);
	return /* @__PURE__ */ jsxs("q", { children: [
		String(a === b),
		String(getObj(obj, 1) === getObj(obj, 1)),
		String(getObj(obj, 1) === getObj(obj, 2))
	] });
}
const cached = () => /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx(Cached, { k: "a" }), /* @__PURE__ */ jsx(Cached, { k: "b" })] });
const lazyComponent = () => {
	const L = lazy(async () => {
		await wait(1);
		return { default: Slow };
	});
	return /* @__PURE__ */ jsx(Suspense, { children: /* @__PURE__ */ jsx(L, {}) });
};
const throwLate = () => /* @__PURE__ */ jsx(Suspense, {
	fallback: "f",
	children: /* @__PURE__ */ jsx(Late, {})
});
async function Late() {
	await wait(1);
	throw new Error("late");
}
const hints = () => /* @__PURE__ */ jsx(Hints, {});
async function Hints() {
	preload("/a.js", { as: "script" });
	preload("/a.js", { as: "script" });
	preload("/i.png", {
		as: "image",
		imageSrcSet: "/i2.png 2x",
		imageSizes: "5px",
		fetchPriority: "high"
	});
	preload("/f.woff", {
		as: "font",
		type: "font/woff2"
	});
	preinit("/s.css", { as: "style" });
	preinit("/t.css", {
		as: "style",
		precedence: "high",
		crossOrigin: "anonymous"
	});
	preinit("/u.css", {
		as: "style",
		integrity: "x"
	});
	preinit("/b.js", { as: "script" });
	preinit("/c.js", {
		as: "script",
		crossOrigin: "use-credentials"
	});
	preconnect("https://a.test");
	preconnect("https://a.test", { crossOrigin: "" });
	prefetchDNS("https://b.test");
	preloadModule("/m.js");
	preloadModule("/n.js", {
		as: "serviceworker",
		integrity: "q"
	});
	preinitModule("/o.js");
	preinitModule("/p.js", { nonce: "n" });
	await wait(1);
	prefetchDNS("https://late.test");
	return "h";
}
async function* gen() {
	yield 1;
	await wait(1);
	yield { a: "b" };
	yield "text";
	return "end";
}
async function Iterate({ of }) {
	const out = [];
	for await (const x of of) out.push(JSON.stringify(x));
	return out.join();
}
const iterateServer = () => /* @__PURE__ */ jsx(Iterate, { of: gen() });
const actionAfter = () => {
	const f = server(async () => 1, "actions", "late");
	return /* @__PURE__ */ jsx(Suspense, { children: /* @__PURE__ */ jsx(Slow, { children: /* @__PURE__ */ jsx(Form, { action: f.bind(null, wait(1, "x")) }) }) });
};
const abort = () => ({
	node: /* @__PURE__ */ jsxs("div", { children: [
		"a",
		/* @__PURE__ */ jsx(Suspense, {
			fallback: "never",
			children: /* @__PURE__ */ jsx(Slow, { ms: 1e5 })
		}),
		/* @__PURE__ */ jsx(Suspense, {
			fallback: "p",
			children: /* @__PURE__ */ jsx(Await, { promise: new Promise(() => {}) })
		})
	] }),
	abort: 20
});
const nestedShared = () => {
	const o = { q: 1 };
	return /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx(Show, { o }), /* @__PURE__ */ jsx(Suspense, { children: /* @__PURE__ */ jsx(Slow, { children: /* @__PURE__ */ jsx(Show, { o }) }) })] });
};
const asyncInProp = () => /* @__PURE__ */ jsx(Box, {
	x: 1,
	children: /* @__PURE__ */ jsx(Suspense, {
		fallback: "s",
		children: /* @__PURE__ */ jsx(Slow, { v: /* @__PURE__ */ jsx(Slow, { ms: 1 }) })
	})
});
export { abort, actionAfter, asyncInProp, asyncNow, asyncRoot, asyncSlow, cached, hints, iterateServer, lazyComponent, nestedShared, order, promiseProp, promiseReject, promiseShared, promiseText, suspense, throwLate, useHook };
