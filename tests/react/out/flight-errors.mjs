import * as React from "react";
import { jsx, jsxs } from "react/jsx-runtime";
import { client } from "../hosts/react-server.mjs";
// tests/react/flight/errors.jsx
const { Suspense, use } = React;
const Box = client("/clients.js", "Box");
const Show = client("/clients.js", "Show");
function Throws() {
	throw new Error("server");
}
var Thing = class {};
const H = ({ hook }) => hook();
const thrown = () => /* @__PURE__ */ jsx("div", { children: /* @__PURE__ */ jsx(Throws, {}) });
const thrownRoot = () => /* @__PURE__ */ jsx(Throws, {});
const thrownInSuspense = () => /* @__PURE__ */ jsx(Suspense, {
	fallback: "f",
	children: /* @__PURE__ */ jsx(Throws, {})
});
const thrownProp = () => /* @__PURE__ */ jsx(Show, { a: /* @__PURE__ */ jsx(Throws, {}) });
const functionProp = () => /* @__PURE__ */ jsx(Show, { a: () => 1 });
const eventHandler = () => /* @__PURE__ */ jsx(Suspense, { children: /* @__PURE__ */ jsx("button", {
	onClick: () => 1,
	children: "x"
}) });
const classInstance = () => /* @__PURE__ */ jsx(Show, {
	a: new Thing(),
	b: 1
});
const localSymbol = () => /* @__PURE__ */ jsx(Show, {
	a: { x: Symbol("local") },
	b: 1
});
const refProp = () => /* @__PURE__ */ jsx("div", {
	ref: { current: null },
	children: "x"
});
const clientCall = () => /* @__PURE__ */ jsx("div", { children: /* @__PURE__ */ jsx(H, { hook: () => Box() }) });
const digest = () => ({
	node: /* @__PURE__ */ jsx("div", { children: /* @__PURE__ */ jsx(Throws, {}) }),
	options: { digest: (e) => "D:" + e.message }
});
const throwNull = () => /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx(H, { hook: () => {
	throw null;
} }), /* @__PURE__ */ jsx(H, { hook: () => {
	throw "text";
} })] });
export { classInstance, clientCall, digest, eventHandler, functionProp, localSymbol, refProp, throwNull, thrown, thrownInSuspense, thrownProp, thrownRoot };
