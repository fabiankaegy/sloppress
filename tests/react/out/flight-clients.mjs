import { createContext, use, useActionState, useContext, useId, useState } from "react";
import { jsx, jsxs } from "react/jsx-runtime";
// tests/react/flight/clients.jsx
function Counter({ start = 0, children }) {
	const [n] = useState(start);
	const id = useId();
	return /* @__PURE__ */ jsxs("button", {
		id,
		children: [n, children]
	});
}
function Box({ children, ...rest }) {
	return /* @__PURE__ */ jsx("div", {
		"data-props": JSON.stringify(rest),
		children
	});
}
const Theme = createContext("light");
function ThemeProvider({ value, children }) {
	return /* @__PURE__ */ jsx(Theme, {
		value,
		children
	});
}
function Themed() {
	return /* @__PURE__ */ jsx("b", { children: useContext(Theme) });
}
function Await({ promise }) {
	return /* @__PURE__ */ jsx("i", { children: show(use(promise)) });
}
function show(v) {
	if (v === void 0) return "undefined";
	if (v === null) return "null";
	if (typeof v === "bigint") return v + "n";
	if (typeof v === "symbol") return String(v);
	if (typeof v === "function") return "function";
	if (typeof v === "number") return Object.is(v, -0) ? "-0" : String(v);
	if (typeof v !== "object") return JSON.stringify(v);
	if (v instanceof Date) return "Date " + v.getTime();
	if (v instanceof Map) return "Map " + show([...v]);
	if (v instanceof Set) return "Set " + show([...v]);
	if (v instanceof Error) return "Error";
	if (v instanceof FormData) return "FormData " + show([...v]);
	if (Array.isArray(v)) return "[" + v.map(show).join() + "]";
	if (v[Symbol.iterator]) return "Iterator " + show([...v]);
	if (v.$$typeof) return "node";
	return "{" + Object.keys(v).map((k) => k + ":" + show(v[k])).join() + "}";
}
function Show(props) {
	const { children, ...rest } = props;
	return /* @__PURE__ */ jsxs("pre", { children: [show(rest), children] });
}
function Same({ a, b, list }) {
	return /* @__PURE__ */ jsxs("p", { children: [String(a === b), list ? list.map((x) => String(x === list[0])).join() : ""] });
}
function Form({ action, children }) {
	return /* @__PURE__ */ jsxs("form", {
		action,
		children: [children, /* @__PURE__ */ jsx("button", {
			formAction: action,
			children: "go"
		})]
	});
}
function State({ action }) {
	const [state, dispatch] = useActionState(action, "first");
	return /* @__PURE__ */ jsx("form", {
		action: dispatch,
		children: show(state)
	});
}
function Main({ title }) {
	return /* @__PURE__ */ jsx("main", { children: title });
}
function Broken() {
	throw new Error("client");
}
export { Await, Box, Broken, Counter, Form, Same, Show, State, ThemeProvider, Themed, Main as default };
