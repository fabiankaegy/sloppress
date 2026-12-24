import { Suspense, lazy } from "react";
import { client } from "../hosts/react-server.mjs";
import { jsx, jsxs } from "react/jsx-runtime";
// tests/react/flight/cycles.jsx
const c = (name) => client("/clients.js", name);
const Await = c("Await");
const Show = c("Show");
const Same = c("Same");
const Box = c("Box");
const wait = (ms, v) => new Promise((r) => setTimeout(() => r(v), 5 * ms));
const promiseCycle = () => {
	const o = { n: 1 };
	o.p = wait(1, o);
	return /* @__PURE__ */ jsxs(Suspense, { children: [/* @__PURE__ */ jsx(Await, { promise: o.p }), /* @__PURE__ */ jsx(Same, {
		a: o,
		b: o
	})] });
};
const mapInMap = () => {
	const m = /* @__PURE__ */ new Map([["a", 1]]);
	return /* @__PURE__ */ jsx(Same, {
		a: {
			m,
			list: [m]
		},
		b: m
	});
};
const deepRef = () => {
	const o = { q: { r: { s: 1 } } };
	return /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx(Show, { o }), Array.from({ length: 90 }, (_, i) => /* @__PURE__ */ jsx(Box, {
		n: "padding text " + i + "x".repeat(40),
		children: /* @__PURE__ */ jsx(Show, {
			s: o.q.r,
			o: o.q
		})
	}, i))] });
};
const refAcrossSuspense = () => {
	const o = { q: { r: 1 } };
	async function A() {
		await wait(3);
		return /* @__PURE__ */ jsx(Show, { v: o.q });
	}
	async function B() {
		await wait(1);
		return /* @__PURE__ */ jsx(Show, {
			v: o,
			w: o.q
		});
	}
	return /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx(Suspense, {
		fallback: "a",
		children: /* @__PURE__ */ jsx(A, {})
	}), /* @__PURE__ */ jsx(Suspense, {
		fallback: "b",
		children: /* @__PURE__ */ jsx(B, {})
	})] });
};
const lateValue = () => {
	const L = lazy(async () => {
		await wait(2);
		return { default: "late" };
	});
	return /* @__PURE__ */ jsx(Box, {
		a: { text: /* @__PURE__ */ jsx(Suspense, {
			fallback: "z",
			children: L
		}) },
		children: L
	});
};
const sharedPromiseObject = () => {
	const o = { k: 5 };
	const p = wait(2, {
		inner: o,
		again: [o, o]
	});
	return /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx(Suspense, { children: /* @__PURE__ */ jsx(Await, { promise: p }) }), /* @__PURE__ */ jsx(Show, { o })] });
};
const elementInObject = () => {
	const e = /* @__PURE__ */ jsx("i", { children: "shared" });
	return /* @__PURE__ */ jsx(Box, {
		a: 1,
		children: [/* @__PURE__ */ jsx("b", { children: e }, "1"), /* @__PURE__ */ jsx("b", { children: e }, "2")]
	});
};
export { deepRef, elementInObject, lateValue, mapInMap, promiseCycle, refAcrossSuspense, sharedPromiseObject };
