import * as React from "react";
import { Component, createContext, forwardRef, use, useActionState, useCallback, useContext, useDebugValue, useDeferredValue, useEffect, useEffectEvent, useId, useImperativeHandle, useInsertionEffect, useLayoutEffect, useMemo, useOptimistic, useReducer, useRef, useState, useSyncExternalStore, useTransition } from "react";
import { useFormStatus } from "react-dom";
import { Fragment, jsx, jsxs } from "react/jsx-runtime";
// tests/react/fizz/hooks.jsx
const Theme = createContext("light");
const Other = createContext();
const Show = () => /* @__PURE__ */ jsxs("i", { children: [
	useContext(Theme),
	String(useContext(Other)),
	use(Theme)
] });
const context = () => /* @__PURE__ */ jsxs(Fragment, { children: [
	/* @__PURE__ */ jsx(Show, {}),
	/* @__PURE__ */ jsxs(Theme, {
		value: "dark",
		children: [
			/* @__PURE__ */ jsx(Show, {}),
			/* @__PURE__ */ jsxs(Theme.Provider, {
				value: "blue",
				children: [/* @__PURE__ */ jsx(Other, {
					value: 1,
					children: /* @__PURE__ */ jsx(Show, {})
				}), /* @__PURE__ */ jsx(Theme.Consumer, { children: (v) => /* @__PURE__ */ jsx("b", { children: v }) })]
			}),
			/* @__PURE__ */ jsx(Show, {})
		]
	}),
	/* @__PURE__ */ jsx(Show, {}),
	Theme
] });
var C = class extends Component {
	static contextType = Theme;
	render() {
		return this.context;
	}
};
const classContext = () => /* @__PURE__ */ jsxs(Theme, {
	value: "x",
	children: [/* @__PURE__ */ jsx(C, {}), /* @__PURE__ */ jsx(C, {})]
});
const Id = ({ children }) => /* @__PURE__ */ jsx("a", {
	id: useId(),
	children
});
const Ids = () => {
	const a = useId(), b = useId();
	return /* @__PURE__ */ jsxs("p", {
		a,
		b,
		children: [/* @__PURE__ */ jsx(Id, {}), /* @__PURE__ */ jsx(Id, { children: /* @__PURE__ */ jsx(Id, {}) })]
	});
};
const ids = () => ({
	node: /* @__PURE__ */ jsxs(Fragment, { children: [
		/* @__PURE__ */ jsx(Id, {}),
		/* @__PURE__ */ jsx(Ids, {}),
		[
			/* @__PURE__ */ jsx(Id, {}, "a"),
			/* @__PURE__ */ jsx(Id, { children: /* @__PURE__ */ jsx(Ids, {}) }, "b"),
			null,
			/* @__PURE__ */ jsx(Id, {}, "c")
		],
		/* @__PURE__ */ jsx("div", { children: /* @__PURE__ */ jsx("div", { children: /* @__PURE__ */ jsx(Ids, {}) }) })
	] }),
	options: { identifierPrefix: "p\"-" }
});
const Deep = ({ n }) => n ? [
	"x",
	/* @__PURE__ */ jsx(Deep, { n: n - 1 }, "1"),
	n % 3 ? null : /* @__PURE__ */ jsx(Id, {}, "2")
] : /* @__PURE__ */ jsx(Ids, {});
const deepIds = () => /* @__PURE__ */ jsx(Deep, { n: 40 });
const manyIds = () => Array.from({ length: 200 }, (_, i) => i % 17 ? null : /* @__PURE__ */ jsx(Ids, {}, i));
function Counter() {
	const [n, set] = useState(0);
	if (n < 3) set((x) => x + 1);
	const [m, dispatch] = useReducer((s, a) => s + a, 5, (x) => x * 2);
	if (m < 20) {
		dispatch(3);
		dispatch(4);
	}
	const r = useRef(0);
	r.current++;
	const calls = useRef([]);
	const memo = useMemo(() => {
		calls.current.push("m");
		return n;
	}, [n > 2]);
	const cb = useCallback(() => n, []);
	const id = useId();
	return /* @__PURE__ */ jsx("p", {
		id,
		children: [
			n,
			m,
			r.current,
			memo,
			calls.current.length,
			cb()
		].join()
	});
}
const rerender = () => /* @__PURE__ */ jsxs(Fragment, { children: [/* @__PURE__ */ jsx(Counter, {}), /* @__PURE__ */ jsx(Counter, {})] });
function Loop() {
	const [n, set] = useState(0);
	set(n + 1);
	return n;
}
const infinite = () => /* @__PURE__ */ jsx(Loop, {});
const X = forwardRef(function X(p, ref) {
	useEffect(() => {
		throw 1;
	});
	useLayoutEffect(() => {
		throw 1;
	});
	useInsertionEffect(() => {
		throw 1;
	});
	useImperativeHandle(ref, () => 1);
	useDebugValue(1);
	const [pending, start] = useTransition();
	const [o] = useOptimistic("o", () => "x");
	const store = useSyncExternalStore(() => {}, () => "client", () => "server");
	const [s, action, p2] = useActionState(async () => 1, "init");
	const f = useFormStatus(), e = useEffectEvent(() => {});
	const errors = [() => start(() => {}), e].map((g) => {
		try {
			g();
		} catch (x) {
			return x.message;
		}
	});
	return /* @__PURE__ */ jsx(Fragment, { children: /* @__PURE__ */ jsx("form", {
		action,
		children: [
			pending,
			o,
			store,
			s,
			p2,
			f.pending,
			f.data,
			useDeferredValue("a"),
			useDeferredValue("b", "c"),
			typeof e,
			...errors
		].map(String).join("|")
	}) });
});
const rest = () => /* @__PURE__ */ jsx(X, { ref: null });
const outside = () => {
	try {
		useState(1);
	} catch (e) {
		return e instanceof Error && "thrown";
	}
	return "no";
};
const noServerSnapshot = () => React.createElement(() => useSyncExternalStore(() => {}, () => 1));
const lazyInit = () => React.createElement(() => {
	const [a] = useState(() => "lazy");
	const [b] = useState();
	return a + b;
});
const moreHooks = () => React.createElement(() => {
	const [a, s] = useState(0);
	if (!a) s(1);
	else useRef(1);
	return "x";
});
const useWrong = () => React.createElement(() => use(5));
const compiled = () => React.createElement(() => {
	const $ = React.__COMPILER_RUNTIME.c(2);
	let t;
	if ($[0] === Symbol.for("react.memo_cache_sentinel")) {
		t = /* @__PURE__ */ jsx("b", { children: "c" });
		$[0] = t;
	} else t = $[0];
	return t;
});
export { classContext, compiled, context, deepIds, ids, infinite, lazyInit, manyIds, moreHooks, noServerSnapshot, outside, rerender, rest, useWrong };
