import { useActionState } from "react";
import { Fragment, jsx, jsxs } from "react/jsx-runtime";
// tests/react/fizz/forms.jsx
const inputs = () => /* @__PURE__ */ jsxs(Fragment, { children: [
	/* @__PURE__ */ jsx("input", {
		type: "text",
		name: "a",
		value: "1",
		defaultValue: "2",
		onChange: () => {}
	}),
	/* @__PURE__ */ jsx("input", { defaultValue: "2" }),
	/* @__PURE__ */ jsx("input", {
		type: "checkbox",
		checked: false,
		defaultChecked: true
	}),
	/* @__PURE__ */ jsx("input", {
		type: "checkbox",
		defaultChecked: true,
		value: 0
	}),
	/* @__PURE__ */ jsx("input", { value: false }),
	/* @__PURE__ */ jsx("input", {
		value: "",
		name: 5
	}),
	/* @__PURE__ */ jsx("button", {
		value: "v",
		name: "n",
		type: "submit",
		children: "x"
	})
] });
const selects = () => /* @__PURE__ */ jsxs(Fragment, { children: [
	/* @__PURE__ */ jsxs("select", {
		value: "b",
		onChange: () => {},
		children: [
			/* @__PURE__ */ jsx("option", {
				value: "a",
				children: "A"
			}),
			/* @__PURE__ */ jsx("option", {
				value: "b",
				children: "B"
			}),
			/* @__PURE__ */ jsx("option", { children: "b" })
		]
	}),
	/* @__PURE__ */ jsxs("select", {
		defaultValue: ["1", 2],
		multiple: true,
		children: [
			/* @__PURE__ */ jsx("option", { children: "1" }),
			/* @__PURE__ */ jsx("optgroup", {
				label: "g",
				children: /* @__PURE__ */ jsx("option", {
					value: 2,
					children: "two"
				})
			}),
			/* @__PURE__ */ jsxs("option", { children: ["a", 1] })
		]
	}),
	/* @__PURE__ */ jsx("select", { children: /* @__PURE__ */ jsx("option", {
		selected: true,
		children: "x"
	}) }),
	/* @__PURE__ */ jsx("select", {
		defaultValue: "a1",
		children: /* @__PURE__ */ jsxs("option", { children: ["a", 1] })
	}),
	/* @__PURE__ */ jsx("select", {
		value: null,
		children: /* @__PURE__ */ jsx("option", {
			value: "",
			children: "n"
		})
	})
] });
const textareas = () => /* @__PURE__ */ jsxs(Fragment, { children: [
	/* @__PURE__ */ jsx("textarea", {
		value: "a<b",
		onChange: () => {}
	}),
	/* @__PURE__ */ jsx("textarea", { defaultValue: 5 }),
	/* @__PURE__ */ jsx("textarea", { children: "child" }),
	/* @__PURE__ */ jsx("textarea", {}),
	/* @__PURE__ */ jsx("textarea", { value: "" })
] });
const actions = () => /* @__PURE__ */ jsxs(Fragment, { children: [
	/* @__PURE__ */ jsxs("form", {
		action: () => {},
		className: "x",
		method: "post",
		children: [/* @__PURE__ */ jsx("button", {
			formAction: () => {},
			name: "n",
			children: "x"
		}), /* @__PURE__ */ jsx("input", {
			type: "submit",
			formAction: async () => {}
		})]
	}),
	/* @__PURE__ */ jsx("form", {
		action: "/x",
		encType: "multipart/form-data",
		method: "post",
		target: "_blank"
	}),
	/* @__PURE__ */ jsx("button", {
		formAction: "/y",
		formMethod: "get",
		formEncType: "a",
		formTarget: "t",
		children: "y"
	})
] });
const actionsBootstrap = () => ({
	node: /* @__PURE__ */ jsx("form", { action: () => {} }),
	options: {
		bootstrapScripts: ["/a.js"],
		bootstrapScriptContent: "x(\"<\/script>\")",
		nonce: "abc"
	}
});
function serverAction(id, bound = []) {
	const f = async () => {};
	f.$$FORM_ACTION = (prefix) => {
		const data = new FormData();
		data.append("$ACTION_REF_" + prefix, "");
		bound.forEach((b, i) => data.append(`$ACTION_${prefix}:${i}`, String(b)));
		return {
			name: "$ACTION_ID_" + id,
			method: "POST",
			encType: "multipart/form-data",
			data
		};
	};
	f.$$IS_SIGNATURE_EQUAL = (ref, n) => ref === id && n === bound.length;
	f.bind = (self, ...args) => serverAction(id, [...bound, ...args]);
	return f;
}
const server = () => /* @__PURE__ */ jsx(Fragment, { children: /* @__PURE__ */ jsxs("form", {
	action: serverAction("a"),
	children: [
		/* @__PURE__ */ jsx("input", { name: "q" }),
		/* @__PURE__ */ jsx("button", {
			formAction: serverAction("b", [1, "<"]),
			children: "x"
		}),
		/* @__PURE__ */ jsx("input", {
			type: "image",
			formAction: serverAction("c")
		})
	]
}) });
function FormWithLink() {
	const [state, action] = useActionState(serverAction("z"), "start", "/link");
	return /* @__PURE__ */ jsx("form", {
		action,
		children: state
	});
}
const actionState = () => /* @__PURE__ */ jsx(FormWithLink, {});
const formState = () => ({
	node: /* @__PURE__ */ jsxs(Fragment, { children: [/* @__PURE__ */ jsx(FormWithLink, {}), /* @__PURE__ */ jsx("b", {})] }),
	options: { formState: [
		"done",
		"p/link",
		"z",
		0
	] }
});
const formStateOther = () => ({
	node: /* @__PURE__ */ jsxs(Fragment, { children: [/* @__PURE__ */ jsx(FormWithLink, {}), /* @__PURE__ */ jsx("b", {})] }),
	options: { formState: [
		"done",
		"p/other",
		"z",
		0
	] }
});
export { actionState, actions, actionsBootstrap, formState, formStateOther, inputs, selects, server, textareas };
