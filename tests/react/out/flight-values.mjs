import { Fragment, StrictMode, Suspense, forwardRef, lazy, memo, useCallback, useId, useMemo } from "react";
import { client, server } from "../hosts/react-server.mjs";
import { Fragment as Fragment$1, jsx, jsxs } from "react/jsx-runtime";
// tests/react/flight/values.jsx
const c = (name) => client("/clients.js", name);
const Counter = c("Counter");
const Box = c("Box");
const Show = c("Show");
const Same = c("Same");
const Themed = c("Themed");
const ThemeProvider = c("ThemeProvider");
const Form = c("Form");
const State = c("State");
const Main = c("default");
const act = server(async (a) => a, "actions", "act");
const text = () => "hello";
const number = () => 5;
const nul = () => null;
const undef = () => void 0;
const bool = () => true;
const dollar = () => "$money";
const list = () => [
	"a",
	1,
	null,
	/* @__PURE__ */ jsx("b", { children: "x" }, "x")
];
const tag = () => /* @__PURE__ */ jsxs("div", {
	className: "a",
	id: void 0,
	"data-x": null,
	children: [
		/* @__PURE__ */ jsx("span", { children: "1" }),
		2,
		"$3"
	]
});
const fragment = () => /* @__PURE__ */ jsxs(Fragment$1, { children: [/* @__PURE__ */ jsx("i", { children: "1" }), /* @__PURE__ */ jsx("i", { children: "2" })] });
const keyedFragment = () => /* @__PURE__ */ jsx(Fragment, { children: /* @__PURE__ */ jsx("i", { children: "1" }) }, "k");
function Hello({ name, children }) {
	return /* @__PURE__ */ jsxs("p", { children: [
		"Hello ",
		name,
		children
	] });
}
const component = () => /* @__PURE__ */ jsx(Hello, {
	name: "you",
	children: /* @__PURE__ */ jsx("b", { children: "!" })
});
const keyed = () => /* @__PURE__ */ jsx("ul", { children: [
	1,
	2,
	3
].map((n) => /* @__PURE__ */ jsx(Item, { n }, n)) });
function Item({ n }) {
	return /* @__PURE__ */ jsx("li", { children: n });
}
function Two() {
	return [/* @__PURE__ */ jsx("i", { children: "1" }, "a"), /* @__PURE__ */ jsx("i", { children: "2" }, "b")];
}
const arrays = () => /* @__PURE__ */ jsxs("div", { children: [
	/* @__PURE__ */ jsx(Two, {}),
	/* @__PURE__ */ jsx(Two, {}, "z"),
	/* @__PURE__ */ jsx(Item, { n: /* @__PURE__ */ jsx(Two, {}, "w") }, "q")
] });
function Nested({ depth }) {
	return depth ? /* @__PURE__ */ jsx(Nested, { depth: depth - 1 }, "d" + depth) : /* @__PURE__ */ jsx("em", { children: "end" });
}
const nestedKeys = () => /* @__PURE__ */ jsx(Nested, { depth: 4 });
function Un() {
	return /* @__PURE__ */ jsx(Two, {});
}
const slots = () => /* @__PURE__ */ jsxs(Fragment$1, { children: [
	/* @__PURE__ */ jsx(Un, {}),
	/* @__PURE__ */ jsx(Un, {}, "u"),
	/* @__PURE__ */ jsx(Hello, {
		name: "a",
		children: /* @__PURE__ */ jsx(Un, {})
	})
] });
const M = memo(function M({ a }) {
	return /* @__PURE__ */ jsx("u", { children: a });
});
const F = forwardRef(function F({ a }, ref) {
	return /* @__PURE__ */ jsxs("s", { children: [a, String(ref)] });
});
const wrappers = () => /* @__PURE__ */ jsxs("div", { children: [
	/* @__PURE__ */ jsx(M, { a: 1 }),
	/* @__PURE__ */ jsx(F, { a: 2 }),
	/* @__PURE__ */ jsx(StrictMode, { children: /* @__PURE__ */ jsx(M, { a: 3 }) })
] });
const clients = () => /* @__PURE__ */ jsxs("div", { children: [
	/* @__PURE__ */ jsx(Counter, {
		start: 3,
		children: "c"
	}),
	/* @__PURE__ */ jsx(Counter, {}, "k"),
	/* @__PURE__ */ jsx(Box, {
		a: 1,
		b: "two",
		c: [1, { d: null }],
		children: /* @__PURE__ */ jsx(Hello, { name: "in" })
	}),
	/* @__PURE__ */ jsx(Main, { title: "t" })
] });
const suspense = () => /* @__PURE__ */ jsx(Suspense, {
	fallback: /* @__PURE__ */ jsx("i", { children: "wait" }),
	children: /* @__PURE__ */ jsx(Hello, { name: "s" })
});
const suspenseKey = () => /* @__PURE__ */ jsx(Suspense, {
	fallback: null,
	children: /* @__PURE__ */ jsx(Un, {})
}, "s");
const values = () => /* @__PURE__ */ jsx(Show, {
	a: void 0,
	b: null,
	c: -0,
	d: 0,
	e: 1e400,
	f: -1e400,
	g: NaN,
	h: 1.5,
	i: 1e21,
	j: true,
	k: "$x",
	l: 12345678901234567890n,
	m: /* @__PURE__ */ new Date(0x18bcfe5687b),
	n: /* @__PURE__ */ new Date(NaN),
	o: Symbol.for("hi"),
	p: /* @__PURE__ */ new Error("secret"),
	q: 1e-7,
	r: .1 + .2
});
const collections = () => /* @__PURE__ */ jsx(Show, {
	a: /* @__PURE__ */ new Map([["x", 1], [{ y: 1 }, /* @__PURE__ */ new Set([1, "b"])]]),
	b: /* @__PURE__ */ new Set([
		"$a",
		null,
		void 0
	]),
	c: [
		[],
		{},
		[[]]
	]
});
const formData = () => {
	const f = new FormData();
	f.append("a", "1");
	f.append("a", "2");
	f.append("b", "$");
	return /* @__PURE__ */ jsx(Show, { f });
};
const iterators = () => {
	const it = [1, 2][Symbol.iterator]();
	return /* @__PURE__ */ jsx(Show, {
		a: it,
		b: (function* () {
			yield "x";
			yield "y";
		})()
	});
};
const iterableChild = () => /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ new Set(["a", "b"]), (function* () {
	yield "x";
	yield "y";
})()] });
const shared = () => {
	const o = { deep: { x: 1 } };
	return /* @__PURE__ */ jsx(Same, {
		a: o,
		b: o,
		list: [
			o.deep,
			o.deep,
			o.deep
		]
	});
};
const sharedAcross = () => {
	const o = { x: [1] };
	return /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx(Show, { v: o }), /* @__PURE__ */ jsx(Show, {
		v: o,
		w: o.x
	})] });
};
const sharedElement = () => {
	const e = /* @__PURE__ */ jsx("b", { children: "same" });
	return /* @__PURE__ */ jsxs("div", { children: [
		e,
		e,
		/* @__PURE__ */ jsx(Box, {
			x: 1,
			children: e
		})
	] });
};
const sharedProps = () => {
	const p = { style: { color: "red" } };
	return /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx("p", { ...p }), /* @__PURE__ */ jsx("p", { ...p })] });
};
const colonNames = () => {
	const o = { z: 1 };
	return /* @__PURE__ */ jsx(Show, { v: {
		"a:b": o,
		c: o,
		"q'\"": o,
		d: o
	} });
};
const cycle = () => {
	const o = { name: "o" };
	o.self = o;
	return /* @__PURE__ */ jsx(Same, {
		a: o,
		b: o.self
	});
};
const cycleDeep = () => {
	const a = { n: 1 }, b = {
		a,
		n: 2
	};
	a.b = b;
	return /* @__PURE__ */ jsx(Same, {
		a,
		b: b.a
	});
};
const cycleMap = () => {
	const m = /* @__PURE__ */ new Map();
	const o = {
		m,
		n: 1
	};
	m.set("o", o);
	return /* @__PURE__ */ jsx(Same, {
		a: o,
		b: o
	});
};
const cycleSet = () => {
	const o = { n: 1 };
	o.s = /* @__PURE__ */ new Set([o]);
	return /* @__PURE__ */ jsx(Same, {
		a: o,
		b: o
	});
};
const longText = () => /* @__PURE__ */ jsx("p", {
	title: "x".repeat(2e3),
	children: "é".repeat(1500)
});
const longSame = () => {
	const t = "y".repeat(1100);
	return /* @__PURE__ */ jsxs("div", { children: [t, t] });
};
const manyRows = () => /* @__PURE__ */ jsx("ul", { children: Array.from({ length: 200 }, (_, i) => /* @__PURE__ */ jsx("li", {
	className: "item",
	children: "text number " + i
}, i)) });
const manyComponents = () => /* @__PURE__ */ jsx("ul", { children: Array.from({ length: 120 }, (_, i) => /* @__PURE__ */ jsx(Hello, {
	name: "person number " + i,
	children: /* @__PURE__ */ jsx(Counter, { start: i })
}, i)) });
const manyObjects = () => {
	const all = Array.from({ length: 150 }, (_, i) => ({
		id: i,
		label: "object " + i
	}));
	return /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx(Show, { all }), /* @__PURE__ */ jsx(Show, { some: all.slice(100, 105) })] });
};
const context = () => /* @__PURE__ */ jsx(ThemeProvider, {
	value: "dark",
	children: /* @__PURE__ */ jsx(Themed, {})
});
const actions = () => /* @__PURE__ */ jsxs("div", { children: [
	/* @__PURE__ */ jsx(Form, {
		action: act,
		children: "x"
	}),
	/* @__PURE__ */ jsx(Form, { action: act.bind(null, 1, { a: [2] }) }),
	/* @__PURE__ */ jsx(State, { action: act }),
	/* @__PURE__ */ jsx(State, { action: act.bind(null, /* @__PURE__ */ new Map([[1, "x"]]), "$y") })
] });
const actionTwice = () => /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx(Show, {
	a: act,
	b: act
}), /* @__PURE__ */ jsx("form", { action: act })] });
function Id() {
	return /* @__PURE__ */ jsxs("label", {
		htmlFor: useId(),
		children: [
			useId(),
			useMemo(() => 4, []),
			useCallback(() => 5)()
		]
	});
}
const ids = () => ({
	node: /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx(Id, {}), /* @__PURE__ */ jsx(Id, {})] }),
	options: { identifierPrefix: "p-" }
});
const toJson = () => /* @__PURE__ */ jsx(Show, { v: { toJSON() {
	return { shown: 1 };
} } });
const noscript = () => /* @__PURE__ */ jsxs("div", { children: [
	/* @__PURE__ */ jsx("noscript", { children: /* @__PURE__ */ jsx("img", { src: "/a.png" }) }),
	/* @__PURE__ */ jsx("picture", { children: /* @__PURE__ */ jsx("img", { src: "/b.png" }) }),
	/* @__PURE__ */ jsx("img", { src: "/c.png" }),
	/* @__PURE__ */ jsx("img", { src: "/c.png" }),
	/* @__PURE__ */ jsx("img", {
		src: "/d.png",
		loading: "lazy"
	}),
	/* @__PURE__ */ jsx("img", { src: "data:x" }),
	/* @__PURE__ */ jsx("img", {
		srcSet: "/e.png 2x",
		sizes: "1px",
		crossOrigin: "anonymous"
	})
] });
const links = () => /* @__PURE__ */ jsxs("div", { children: [
	/* @__PURE__ */ jsx("link", {
		rel: "preload",
		href: "/a.woff",
		as: "font",
		type: "font/woff2"
	}),
	/* @__PURE__ */ jsx("link", {
		rel: "stylesheet",
		href: "/s.css",
		precedence: "default"
	}),
	/* @__PURE__ */ jsx("link", {
		rel: "modulepreload",
		href: "/m.js"
	}),
	/* @__PURE__ */ jsx("link", {
		rel: "stylesheet",
		href: "/t.css",
		itemProp: "x"
	})
] });
const lazyElement = () => /* @__PURE__ */ jsx("div", { children: lazy(() => ({ then(r) {
	r({ default: /* @__PURE__ */ jsx("b", { children: "lazy" }) });
} })) });
const zeroKeys = () => /* @__PURE__ */ jsx(Show, { v: {
	2: "b",
	1: "a",
	z: 0,
	__proto: 1
} });
const unicode = () => /* @__PURE__ */ jsx(Show, { v: "a\u2028b\0c😀<\/script>" });
const title = () => /* @__PURE__ */ jsxs(Fragment$1, { children: [/* @__PURE__ */ jsx("title", { children: "x" }), /* @__PURE__ */ jsx("meta", {
	name: "a",
	content: "b"
})] });
export { actionTwice, actions, arrays, bool, clients, collections, colonNames, component, context, cycle, cycleDeep, cycleMap, cycleSet, dollar, formData, fragment, ids, iterableChild, iterators, keyed, keyedFragment, lazyElement, links, list, longSame, longText, manyComponents, manyObjects, manyRows, nestedKeys, noscript, nul, number, shared, sharedAcross, sharedElement, sharedProps, slots, suspense, suspenseKey, tag, text, title, toJson, undef, unicode, values, wrappers, zeroKeys };
